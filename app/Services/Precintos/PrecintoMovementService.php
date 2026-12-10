<?php

namespace App\Services\Precintos;

use App\Models\City;
use App\Models\Customer;
use App\Models\Precinto;
use App\Models\PrecintoCount;
use App\Models\PrecintoMovement;
use App\Models\PrecintoPackage;
use App\Models\PrecintoPurchaseGroup;
use App\Models\PrecintoProduct;
use App\Models\PrecintoPurchase;
use App\Models\PrecintoRequester;
use App\Models\PrecintoVehicle;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;

class PrecintoMovementService
{
    public function nextGroupCode(string $type): string
    {
        $prefix = $type === 'CAJA' ? 'CJ-' : 'BS-';
        $lastNumber = \App\Models\PrecintoPurchaseGroup::query()
            ->where('code', 'like', $prefix . '%')
            ->pluck('code')
            ->map(fn ($code) => (int) preg_replace('/\D/', '', (string) $code))
            ->max() ?: 0;

        return $prefix . str_pad((string) ($lastNumber + 1), 3, '0', STR_PAD_LEFT);
    }

    public function mainCity(): City
    {
        $city = $this->findCity(config('precintos.main_city', 'BOGOTA'));

        if (!$city) {
            throw ValidationException::withMessages([
                'origin_city_id' => 'No existe la regional principal BOGOTA en la tabla cities.',
            ]);
        }

        return $city;
    }

    public function findCity($value): ?City
    {
        $key = PrecintoNormalizer::cityKey($value);

        if ($key === '') {
            return null;
        }

        return City::query()
            ->get(['city_id', 'city_name', 'city_store'])
            ->first(fn (City $city) => PrecintoNormalizer::cityKey($city->city_name) === $key
                || PrecintoNormalizer::cityKey($city->city_store) === $key);
    }

    public function resolveCity($value): City
    {
        $city = $this->findCity($value);

        if (!$city) {
            throw ValidationException::withMessages([
                'city_id' => "La regional '{$value}' no existe en /cities.",
            ]);
        }

        return $city;
    }

    public function registerPurchase(array $data): PrecintoPurchase
    {
        $product = PrecintoProduct::query()->findOrFail($data['product_id']);
        if (!empty($data['packaging_type']) && $data['packaging_type'] !== $product->packaging_type) {
            throw ValidationException::withMessages([
                'packaging_type' => 'El embalaje seleccionado no corresponde al producto.',
            ]);
        }
        $city = $this->resolveCity($data['city_id'] ?? config('precintos.main_city', 'BOGOTA'));
        $groupData = $data['groups'] ?? [];
        $legacyPurchase = $groupData === [];
        $scannedSerials = $this->resolveSerials(['serials' => $data['serials'] ?? null]);
        if ($groupData !== []) {
            $scannedSerials = collect($groupData)
                ->flatMap(fn ($group) => $this->resolveSerials(['serials' => $group['serials'] ?? null]))
                ->unique()
                ->values()
                ->all();
        }
        $quantity = $scannedSerials !== []
            ? count($scannedSerials)
            : (int) ($data['quantity'] ?? 0);
        $date = PrecintoNormalizer::date($data['date'] ?? null, now()->toDateString());

        if ($quantity <= 0) {
            throw ValidationException::withMessages(['quantity' => 'La cantidad debe ser mayor que cero.']);
        }

        if ($date > now()->toDateString()) {
            throw ValidationException::withMessages(['date' => 'La fecha no puede ser futura.']);
        }

        $package = null;
        if (!empty($data['package_id'])) {
            $package = PrecintoPackage::query()
                ->where('product_id', $product->id)
                ->findOrFail($data['package_id']);
        }

        $importKey = $data['import_key'] ?? sha1(implode('|', [
            $product->id,
            $city->city_id,
            $date,
            $quantity,
            implode(',', $scannedSerials),
            PrecintoNormalizer::key($data['notes'] ?? ''),
        ]));

        return DB::transaction(function () use ($data, $product, $city, $quantity, $date, $package, $importKey, $scannedSerials, $groupData, $legacyPurchase) {
            $purchase = PrecintoPurchase::query()->firstOrCreate(
                ['import_key' => $importKey],
                [
                    'product_id' => $product->id,
                    'city_id' => $city->city_id,
                    'date' => $date,
                    'type' => $data['type'] ?? 'COMPRA',
                    'quantity' => $quantity,
                    'serial_from' => $data['serial_from'] ?? ($scannedSerials[0] ?? null),
                    'serial_to' => $data['serial_to'] ?? (count($scannedSerials) > 1 ? end($scannedSerials) : null),
                    'person' => $data['person'] ?? null,
                    'audit' => true,
                    'notes' => $data['notes'] ?? null,
                    'created_by' => $data['created_by'] ?? auth()->id(),
                ]
            );

            $groupData = $groupData !== [] ? $groupData : [[
                'type' => $product->packaging_type,
                'code' => 'GENERAL',
                'serials' => $data['serials'] ?? null,
                'serial_from' => $data['serial_from'] ?? null,
                'serial_to' => $data['serial_to'] ?? null,
            ]];

            foreach ($groupData as $groupInput) {
                $groupSerials = $this->resolveSerials([
                    'serials' => $groupInput['serials'] ?? null,
                    'serial_from' => $groupInput['serial_from'] ?? null,
                    'serial_to' => $groupInput['serial_to'] ?? null,
                ]);
                if ($groupSerials === [] && count($groupData) === 1) {
                    $groupSerials = $scannedSerials !== [] ? $scannedSerials : $this->expandRange($purchase->serial_from, $purchase->serial_to);
                }
                $group = \App\Models\PrecintoPurchaseGroup::query()->firstOrCreate(
                    ['purchase_id' => $purchase->id, 'code' => trim((string) ($groupInput['code'] ?? 'GENERAL'))],
                    [
                        'type' => in_array($groupInput['type'] ?? $product->packaging_type, ['CAJA', 'BOLSA'], true) ? $groupInput['type'] : $product->packaging_type,
                        'status' => 'ABIERTA',
                        'quantity' => count($groupSerials),
                    ]
                );
                if ($groupSerials !== []) {
                    $this->generateSeals(
                        $purchase,
                        $package?->id,
                        $city->city_id,
                        $groupSerials,
                        $group->id,
                        $legacyPurchase ? Precinto::ZONE_REGIONAL : Precinto::ZONE_BLOCKS
                    );
                }
            }

            return $purchase->fresh(['product', 'city']);
        });
    }

    /**
     * Genera los seriales de un rango de compra en la custodia de la sede.
     */
    public function generateSeals(
        PrecintoPurchase $purchase,
        ?int $packageId = null,
        ?int $cityId = null,
        array $serials = [],
        ?int $groupId = null,
        string $storageZone = Precinto::ZONE_BLOCKS
    ): int
    {
        $serials = $serials !== []
            ? $serials
            : $this->expandRange($purchase->serial_from, $purchase->serial_to);

        if (empty($serials)) {
            return 0;
        }

        $cityId = $cityId ?: $purchase->city_id;
        $now = now();
        $rows = [];

        foreach ($serials as $serial) {
            $original = PrecintoNormalizer::serialOriginal($serial);
            $normalized = PrecintoNormalizer::serial($serial);

            if ($normalized === '') {
                continue;
            }

            $rows[] = [
                'product_id' => $purchase->product_id,
                'package_id' => $packageId,
                'purchase_group_id' => $groupId,
                'serial' => $original,
                'serial_normalized' => $normalized,
                'status' => Precinto::STATUS_AVAILABLE,
                'current_city_id' => $cityId,
                'storage_zone' => $storageZone,
                'no_custody' => false,
                'created_at' => $now,
                'updated_at' => $now,
            ];

            if (count($rows) >= 500) {
                Precinto::query()->insertOrIgnore($rows);
                $rows = [];
            }
        }

        if ($rows !== []) {
            Precinto::query()->insertOrIgnore($rows);
        }

        return count($serials);
    }

    /**
     * @return Collection<int, PrecintoMovement>
     */
    public function registerExit(array $data): Collection
    {
        $product = PrecintoProduct::query()->findOrFail($data['product_id']);
        $origin = $this->resolveCity($data['origin_city_id'] ?? config('precintos.main_city', 'BOGOTA'));
        $role = $this->normalizeRole($data['role'] ?? null);
        $date = PrecintoNormalizer::date($data['date'] ?? null, now()->toDateString());

        if ($date > now()->toDateString()) {
            throw ValidationException::withMessages(['date' => 'La fecha no puede ser futura.']);
        }

        $package = null;
        if (!empty($data['package_id'])) {
            $package = PrecintoPackage::query()
                ->where('product_id', $product->id)
                ->findOrFail($data['package_id']);
        }

        $purchaseGroup = null;
        if (!empty($data['purchase_group_id'])) {
            $purchaseGroup = PrecintoPurchaseGroup::query()
                ->with('purchase')
                ->whereHas('purchase', fn ($query) => $query->where('product_id', $product->id))
                ->findOrFail($data['purchase_group_id']);
        }

        $customer = null;
        $vehicle = null;
        $destination = $origin;
        $cityOut = null;
        $deliveredAt = null;

        if ($role === PrecintoMovement::ROLE_CLIENT) {
            if (empty($data['customer_id'])) {
                throw ValidationException::withMessages(['customer_id' => 'La salida a cliente exige un cliente.']);
            }
            $customer = Customer::query()->findOrFail($data['customer_id']);
            $cityOut = $origin;
            $deliveredAt = $date;
        } elseif ($role === PrecintoMovement::ROLE_PLATE) {
            $plate = PrecintoNormalizer::plate($data['vehicle_plate'] ?? '');

            if (!PrecintoNormalizer::isPlate($plate)) {
                throw ValidationException::withMessages(['vehicle_plate' => 'La placa no tiene un formato valido.']);
            }

            $vehicle = PrecintoVehicle::query()->where('plate', $plate)->first();
            if (!$vehicle) {
                throw ValidationException::withMessages(['vehicle_plate' => 'La placa no existe en el catalogo de vehiculos.']);
            }

            $cityOut = $origin;
            $deliveredAt = $date;
        } else {
            $destination = $this->resolveCity($data['destination_city_id'] ?? '');

            if ($destination->city_id === $origin->city_id && $role !== PrecintoMovement::ROLE_REGIONAL) {
                throw ValidationException::withMessages([
                    'destination_city_id' => 'El destino debe ser diferente al origen para este tipo de salida.',
                ]);
            }
        }

        $serials = $this->resolveSerials($data);
        if (empty($serials)) {
            throw ValidationException::withMessages(['serials' => 'Debes indicar al menos un serial o un rango valido.']);
        }

        if (count($serials) > 5000) {
            throw ValidationException::withMessages(['serials' => 'El maximo por operacion es de 5.000 precintos.']);
        }

        return DB::transaction(function () use (
            $serials, $product, $package, $purchaseGroup, $origin, $destination, $role, $customer, $vehicle,
            $cityOut, $deliveredAt, $date, $data
        ) {
            $seals = Precinto::query()
                ->where('product_id', $product->id)
                ->whereIn('serial_normalized', $serials)
                ->lockForUpdate()
                ->get()
                ->keyBy('serial_normalized');

            $errors = [];
            foreach ($serials as $serial) {
                $seal = $seals->get($serial);
                if (!$seal) {
                    $errors[] = "{$serial}: no existe en custodia.";
                    continue;
                }
                // Una salida a cliente/placa puede venir de una regional (EN_REGIONAL)
                // o de stock regional heredado que aun figura como DISPONIBLE.
                $validRegionalOutput = $role !== PrecintoMovement::ROLE_REGIONAL
                    && ($seal->status === Precinto::STATUS_IN_REGIONAL
                        || ($seal->status === Precinto::STATUS_AVAILABLE
                            && $seal->storage_zone !== Precinto::ZONE_BLOCKS));
                $validWarehouseTransfer = $role === PrecintoMovement::ROLE_REGIONAL
                    && $seal->status === Precinto::STATUS_AVAILABLE;

                if ((!$validRegionalOutput && !$validWarehouseTransfer)
                    || (int) $seal->current_city_id !== (int) $origin->city_id) {
                    $errors[] = "{$serial}: no esta disponible en {$origin->city_name}.";
                    continue;
                }
                if ($role !== PrecintoMovement::ROLE_REGIONAL
                    && Schema::hasColumn('precintos', 'storage_zone')
                    && $seal->storage_zone === Precinto::ZONE_BLOCKS) {
                    $errors[] = "{$serial}: debe trasladarse a una regional antes de entregarse.";
                    continue;
                }
                if ($package && $seal->package_id && (int) $seal->package_id !== (int) $package->id) {
                    $errors[] = "{$serial}: pertenece a otro embalaje.";
                }
                if ($purchaseGroup && (int) $seal->purchase_group_id !== (int) $purchaseGroup->id) {
                    $errors[] = "{$serial}: no pertenece al empaque seleccionado.";
                }
            }

            if ($errors !== []) {
                throw ValidationException::withMessages([
                    'serials' => 'No se registro ningun precinto. ' . implode(' ', array_slice($errors, 0, 20)),
                ]);
            }

            $requester = $this->resolveRequester($data['requester_name'] ?? null, $origin->city_id);
            $movements = collect();

            foreach ($serials as $serial) {
                $seal = $seals->get($serial);

                $movement = PrecintoMovement::create([
                    'date' => $date,
                    'precinto_id' => $seal->id,
                    'requester_id' => $requester?->id,
                    'requester_name' => $requester?->name ?? ($data['requester_name'] ?? null),
                    'authorized_by' => $data['authorized_by'] ?? null,
                    'origin_city_id' => $origin->city_id,
                    'destination_city_id' => $destination->city_id,
                    'role' => $role,
                    'customer_id' => $customer?->customer_id,
                    'vehicle_plate' => $vehicle?->plate,
                    'city_out_id' => $cityOut?->city_id,
                    'delivered_at' => $deliveredAt,
                    'route_origin' => $data['route_origin'] ?? null,
                    'route_destination' => $data['route_destination'] ?? null,
                    'support_returned' => (bool) ($data['support_returned'] ?? false),
                    'notes' => $data['notes'] ?? null,
                    'created_by' => $data['created_by'] ?? auth()->id(),
                ]);

                $seal->update([
                    'status' => $role === PrecintoMovement::ROLE_REGIONAL
                        ? Precinto::STATUS_IN_REGIONAL
                        : Precinto::STATUS_DISPATCHED,
                    'current_city_id' => $role === PrecintoMovement::ROLE_REGIONAL
                        ? $destination->city_id
                        : null,
                    'storage_zone' => $role === PrecintoMovement::ROLE_REGIONAL
                        ? Precinto::ZONE_REGIONAL
                        : ($seal->storage_zone ?? Precinto::ZONE_REGIONAL),
                ]);

                $movements->push($movement);
            }

            return $movements;
        });
    }

    public function transferGroup(int $groupId, array $data): Collection
    {
        $group = \App\Models\PrecintoPurchaseGroup::query()
            ->with('purchase')
            ->findOrFail($groupId);

        if ($group->purchase?->status !== 'CERRADA') {
            throw ValidationException::withMessages(['group_id' => 'La compra debe cerrarse antes de trasladar sus agrupaciones.']);
        }

        $origin = $this->resolveCity($data['origin_city_id'] ?? config('precintos.main_city', 'BOGOTA'));
        $seals = $group->seals()
            ->where('status', Precinto::STATUS_AVAILABLE)
            ->where('current_city_id', $origin->city_id)
            ->where('storage_zone', Precinto::ZONE_BLOCKS)
            ->pluck('serial')
            ->all();

        if ($seals === []) {
            throw ValidationException::withMessages(['group_id' => 'La agrupacion no tiene precintos disponibles en Bloqueos.']);
        }

        $movements = $this->registerExit(array_merge($data, [
            'product_id' => $group->purchase->product_id,
            'origin_city_id' => $origin->city_name,
            'role' => PrecintoMovement::ROLE_REGIONAL,
            'serials' => implode(',', $seals),
            'created_by' => $data['created_by'] ?? auth()->id(),
        ]));

        $group->update(['status' => 'TRASLADADA']);

        return $movements;
    }

    public function transferGroups(array $groupIds, array $data): Collection
    {
        return DB::transaction(function () use ($groupIds, $data) {
            return collect($groupIds)->flatMap(function ($groupId) use ($data) {
                return $this->transferGroup((int) $groupId, $data);
            })->values();
        });
    }

    /**
     * Enlaza los precintos importados con un empaque fisico. Las compras creadas
     * desde la app ya traen su grupo; este metodo solo completa los precintos que
     * llegaron del Excel sin `purchase_group_id`, agrupandolos por embalaje.
     */
    public function syncGroupsFromPackages(): int
    {
        $mainCity = $this->mainCity();
        $linked = 0;

        $packages = PrecintoPackage::query()
            ->with('product:id,code,packaging_type')
            ->orderBy('product_id')
            ->orderBy('name')
            ->get();

        foreach ($packages as $package) {
            $product = $package->product;
            if (!$product) {
                continue;
            }

            $quantity = Precinto::query()->where('package_id', $package->id)->count();
            if ($quantity === 0) {
                continue;
            }

            $purchase = $this->importPurchase($product, $mainCity);
            $type = str_starts_with($package->name, 'CAJA_') ? 'CAJA' : 'BOLSA';

            $group = PrecintoPurchaseGroup::query()
                ->where('code', $package->name)
                ->orderBy('id')
                ->first();

            // Si el empaque ya existia bajo otra compra (por ejemplo una compra
            // manual pequena), se reasocia a la compra principal del producto.
            if ($group && (int) $group->purchase_id !== (int) $purchase->id) {
                $conflict = PrecintoPurchaseGroup::query()
                    ->where('purchase_id', $purchase->id)
                    ->where('code', $package->name)
                    ->whereKeyNot($group->id)
                    ->exists();

                if (!$conflict) {
                    $group->update(['purchase_id' => $purchase->id]);
                }
            }

            $group = PrecintoPurchaseGroup::query()->firstOrCreate(
                ['purchase_id' => $purchase->id, 'code' => $package->name],
                ['type' => $type, 'status' => 'CERRADA', 'quantity' => $quantity]
            );

            $group->update([
                'type' => $type,
                'status' => 'CERRADA',
                'quantity' => $quantity,
            ]);

            $linked += Precinto::query()
                ->where('package_id', $package->id)
                ->whereNull('purchase_group_id')
                ->update(['purchase_group_id' => $group->id]);
        }

        // Precintos sin embalaje: un grupo por producto para que tambien puedan
        // seleccionarse desde el modal de salida.
        Precinto::query()
            ->whereNull('purchase_group_id')
            ->select('product_id')
            ->distinct()
            ->pluck('product_id')
            ->each(function (int $productId) use ($mainCity, &$linked) {
                $product = PrecintoProduct::query()->find($productId);
                if (!$product) {
                    return;
                }

                $purchase = $this->importPurchase($product, $mainCity);
                $type = $product->packaging_type === PrecintoProduct::PACKAGING_BOX ? 'CAJA' : 'BOLSA';

                $group = PrecintoPurchaseGroup::query()->firstOrCreate(
                    ['purchase_id' => $purchase->id, 'code' => 'SIN_EMPAQUE'],
                    ['type' => $type, 'status' => 'CERRADA', 'quantity' => 0]
                );

                $pending = Precinto::query()
                    ->where('product_id', $productId)
                    ->whereNull('purchase_group_id')
                    ->count();

                $group->update([
                    'type' => $type,
                    'status' => 'CERRADA',
                    'quantity' => $group->seals()->count() + $pending,
                ]);

                $linked += Precinto::query()
                    ->where('product_id', $productId)
                    ->whereNull('purchase_group_id')
                    ->update(['purchase_group_id' => $group->id]);
            });

        // La zona fisica se deriva del estado: lo disponible en la bodega
        // principal vive en BLOQUEOS y lo que ya esta en una regional (o salio)
        // queda en REGIONAL. Corrige datos importados antes de este ajuste.
        Precinto::query()
            ->where('status', Precinto::STATUS_AVAILABLE)
            ->where('current_city_id', $mainCity->city_id)
            ->update(['storage_zone' => Precinto::ZONE_BLOCKS]);

        Precinto::query()
            ->where('status', '!=', Precinto::STATUS_AVAILABLE)
            ->update(['storage_zone' => Precinto::ZONE_REGIONAL]);

        return $linked;
    }

    private function importPurchase(PrecintoProduct $product, City $mainCity): PrecintoPurchase
    {
        return PrecintoPurchase::query()
            ->where('product_id', $product->id)
            ->orderByRaw('CASE WHEN city_id = ? THEN 0 ELSE 1 END', [$mainCity->city_id])
            ->orderByDesc('quantity')
            ->orderBy('id')
            ->first()
            ?: PrecintoPurchase::query()->create([
                'product_id' => $product->id,
                'city_id' => $mainCity->city_id,
                'date' => now()->toDateString(),
                'type' => 'INVENTARIO_INICIAL',
                'status' => 'CERRADA',
                'closed_at' => now(),
                'quantity' => 0,
                'person' => 'IMPORTACION',
                'audit' => false,
                'notes' => 'Empaques creados desde la importacion.',
                'created_by' => auth()->id(),
            ]);
    }

    public function markSupportReceived(
        array $movementIds,
        ?string $date = null,
        ?int $userId = null,
        ?string $filePath = null,
        ?string $fileName = null
    ): int
    {
        $date = PrecintoNormalizer::date($date, now()->toDateString());

        $values = [
            'support_returned' => true,
            'support_received_at' => $date,
            'updated_at' => now(),
        ];

        if (Schema::hasColumn('precinto_movements', 'support_file_path')) {
            $values['support_file_path'] = $filePath;
            $values['support_file_name'] = $fileName;
        }

        return PrecintoMovement::query()->whereIn('id', $movementIds)->update($values);
    }

    public function markRegionalReceived(array $movementIds, int $userId, ?string $date = null, ?int $cityId = null): int
    {
        $date = PrecintoNormalizer::date($date, now()->toDateString());

        return PrecintoMovement::query()
            ->whereIn('id', $movementIds)
            ->where('role', PrecintoMovement::ROLE_REGIONAL)
            ->whereNull('regional_received_at')
            ->when($cityId, fn ($query) => $query->where('destination_city_id', $cityId))
            ->update([
                'regional_received_at' => $date,
                'regional_received_by' => $userId,
                'updated_at' => now(),
            ]);
    }

    public function registerCount(array $data): PrecintoCount
    {
        $product = PrecintoProduct::query()->findOrFail($data['product_id']);
        $city = $this->resolveCity($data['city_id']);
        $date = PrecintoNormalizer::date($data['date'] ?? null, now()->toDateString());
        $quantity = (int) ($data['quantity'] ?? 0);

        if ($quantity < 0) {
            throw ValidationException::withMessages(['quantity' => 'El conteo no puede ser negativo.']);
        }

        if ($date > now()->toDateString()) {
            throw ValidationException::withMessages(['date' => 'La fecha no puede ser futura.']);
        }

        return PrecintoCount::query()->updateOrCreate(
            [
                'product_id' => $product->id,
                'city_id' => $city->city_id,
                'date' => $date,
            ],
            [
                'quantity' => $quantity,
                'notes' => $data['notes'] ?? null,
                'user_id' => $data['user_id'] ?? auth()->id(),
            ]
        );
    }

    public function resolveRequester(?string $name, ?int $cityId = null): ?PrecintoRequester
    {
        $name = PrecintoNormalizer::text($name);

        if ($name === '') {
            return null;
        }

        $key = PrecintoNormalizer::key($name);
        $requester = PrecintoRequester::query()
            ->get()
            ->first(fn (PrecintoRequester $item) => PrecintoNormalizer::key($item->name) === $key);

        if ($requester) {
            return $requester;
        }

        return PrecintoRequester::create([
            'name' => $name,
            'city_id' => $cityId,
        ]);
    }

    public function normalizeRole($role): string
    {
        $key = PrecintoNormalizer::key($role);

        return match ($key) {
            'PLACA' => PrecintoMovement::ROLE_PLATE,
            'REGIONAL' => PrecintoMovement::ROLE_REGIONAL,
            'CLIENTE', 'CLIENTES' => PrecintoMovement::ROLE_CLIENT,
            default => throw ValidationException::withMessages(['role' => 'El rol debe ser CLIENTE, PLACA o REGIONAL.']),
        };
    }

    public function resolveSerials(array $data): array
    {
        $serials = [];

        if (!empty($data['serials'])) {
            $parts = preg_split('/[\s,;]+/', (string) $data['serials']) ?: [];
            foreach ($parts as $part) {
                $normalized = PrecintoNormalizer::serial($part);
                if ($normalized !== '') {
                    $serials[$normalized] = true;
                }
            }
        }

        if (empty($serials) && (!empty($data['serial_from']) || !empty($data['serial_to']))) {
            foreach ($this->expandRange($data['serial_from'] ?? null, $data['serial_to'] ?? null) as $serial) {
                $normalized = PrecintoNormalizer::serial($serial);
                if ($normalized !== '') {
                    $serials[$normalized] = true;
                }
            }
        }

        return array_keys($serials);
    }

    /**
     * @return string[]
     */
    public function expandRange($from, $to): array
    {
        $from = PrecintoNormalizer::serialOriginal($from);
        $to = PrecintoNormalizer::serialOriginal($to);

        if ($from === '' && $to === '') {
            return [];
        }

        if ($to === '') {
            return [$from];
        }

        $fromDigits = preg_replace('/\D/', '', $from) ?? '';
        $toDigits = preg_replace('/\D/', '', $to) ?? '';

        if ($fromDigits === '' || $toDigits === '') {
            return [$from, $to];
        }

        $start = (int) $fromDigits;
        $end = (int) $toDigits;

        if ($start > $end) {
            [$start, $end] = [$end, $start];
        }

        if (($end - $start) > 50000) {
            throw ValidationException::withMessages(['serial_from' => 'El rango de seriales es demasiado grande.']);
        }

        $prefix = '';
        if (preg_match('/^[A-Za-z]+/', $from, $matches)) {
            $prefix = $matches[0];
        }

        $length = strlen($fromDigits);
        $serials = [];

        for ($number = $start; $number <= $end; $number++) {
            $digits = str_pad((string) $number, $length, '0', STR_PAD_LEFT);
            $serials[] = $prefix . $digits;
        }

        return $serials;
    }
}
