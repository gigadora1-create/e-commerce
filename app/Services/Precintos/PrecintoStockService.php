<?php

namespace App\Services\Precintos;

use App\Models\City;
use App\Models\Precinto;
use App\Models\PrecintoCount;
use App\Models\PrecintoDamageReport;
use App\Models\PrecintoMovement;
use App\Models\PrecintoProduct;
use App\Models\PrecintoPurchase;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class PrecintoStockService
{
    public function rows(array $filters = []): Collection
    {
        $products = PrecintoProduct::query()
            ->where('is_active', true)
            ->when(!empty($filters['product_id']), fn ($query) => $query->whereKey($filters['product_id']))
            ->orderBy('code')
            ->get();

        $cities = City::query()
            ->when(!empty($filters['city_id']), fn ($query) => $query->where('city_id', $filters['city_id']))
            ->orderBy('city_name')
            ->get(['city_id', 'city_name', 'city_store']);

        $purchases = DB::table('precinto_purchases')
            ->selectRaw('product_id, city_id, SUM(quantity) as quantity')
            ->groupBy('product_id', 'city_id')
            ->get()
            ->keyBy(fn ($row) => $row->product_id . '|' . $row->city_id);

        $inbound = DB::table('precinto_movements as m')
            ->join('precintos as s', 's.id', '=', 'm.precinto_id')
            ->selectRaw('s.product_id, m.destination_city_id as city_id, COUNT(*) as quantity')
            ->where('m.role', PrecintoMovement::ROLE_REGIONAL)
            ->whereColumn('m.destination_city_id', '<>', 'm.origin_city_id')
            ->groupBy('s.product_id', 'm.destination_city_id')
            ->get()
            ->keyBy(fn ($row) => $row->product_id . '|' . $row->city_id);

        $outbound = DB::table('precinto_movements as m')
            ->join('precintos as s', 's.id', '=', 'm.precinto_id')
            ->selectRaw('s.product_id, m.city_out_id as city_id, COUNT(*) as quantity')
            ->whereIn('m.role', [PrecintoMovement::ROLE_CLIENT, PrecintoMovement::ROLE_PLATE])
            ->whereNotNull('m.city_out_id')
            ->groupBy('s.product_id', 'm.city_out_id')
            ->get()
            ->keyBy(fn ($row) => $row->product_id . '|' . $row->city_id);

        $transfersOut = DB::table('precinto_movements as m')
            ->join('precintos as s', 's.id', '=', 'm.precinto_id')
            ->selectRaw('s.product_id, m.origin_city_id as city_id, COUNT(*) as quantity')
            ->where('m.role', PrecintoMovement::ROLE_REGIONAL)
            ->whereColumn('m.destination_city_id', '<>', 'm.origin_city_id')
            ->groupBy('s.product_id', 'm.origin_city_id')
            ->get()
            ->keyBy(fn ($row) => $row->product_id . '|' . $row->city_id);

        $pendingSupport = DB::table('precinto_movements as m')
            ->join('precintos as s', 's.id', '=', 'm.precinto_id')
            ->selectRaw('s.product_id, m.city_out_id as city_id, COUNT(*) as quantity')
            ->whereIn('m.role', [PrecintoMovement::ROLE_CLIENT, PrecintoMovement::ROLE_PLATE])
            ->whereNotNull('m.city_out_id')
            ->where('m.support_returned', false)
            ->groupBy('s.product_id', 'm.origin_city_id')
            ->get()
            ->keyBy(fn ($row) => $row->product_id . '|' . $row->city_id);

        $pendingRegional = DB::table('precinto_movements as m')
            ->join('precintos as s', 's.id', '=', 'm.precinto_id')
            ->selectRaw('s.product_id, m.destination_city_id as city_id, COUNT(*) as quantity')
            ->where('m.role', PrecintoMovement::ROLE_REGIONAL)
            ->whereNull('m.regional_received_at')
            ->groupBy('s.product_id', 'm.destination_city_id')
            ->get()
            ->keyBy(fn ($row) => $row->product_id . '|' . $row->city_id);

        $physical = $this->latestCounts();

        $availableSeals = DB::table('precintos')
            ->selectRaw('product_id, current_city_id as city_id, COUNT(*) as quantity')
            ->whereIn('status', [Precinto::STATUS_AVAILABLE, Precinto::STATUS_IN_REGIONAL])
            ->whereNotNull('current_city_id')
            ->groupBy('product_id', 'current_city_id')
            ->get()
            ->keyBy(fn ($row) => $row->product_id . '|' . $row->city_id);

        $rows = collect();

        foreach ($products as $product) {
            foreach ($cities as $city) {
                $key = $product->id . '|' . $city->city_id;
                $purchased = (int) ($purchases[$key]->quantity ?? 0);
                $received = (int) ($inbound[$key]->quantity ?? 0);
                $delivered = (int) ($outbound[$key]->quantity ?? 0);
                $transferred = (int) ($transfersOut[$key]->quantity ?? 0);
                $theoretical = $purchased + $received - $delivered - $transferred;
                $physicalQuantity = $physical[$key]->quantity ?? null;

                $rows->push((object) [
                    'product_id' => $product->id,
                    'product_code' => $product->code,
                    'product_name' => $product->description,
                    'packaging_type' => $product->packaging_type,
                    'city_id' => $city->city_id,
                    'city_name' => $city->city_name,
                    'purchases' => $purchased,
                    'inbound' => $received,
                    'outbound' => $delivered,
                    'transfers_out' => $transferred,
                    'stock_theoretical' => $theoretical,
                    'stock_physical' => $physicalQuantity,
                    'difference' => $physicalQuantity === null ? null : $theoretical - (int) $physicalQuantity,
                    'pending_support' => (int) ($pendingSupport[$key]->quantity ?? 0),
                    'pending_regional' => (int) ($pendingRegional[$key]->quantity ?? 0),
                    'seals_available' => (int) ($availableSeals[$key]->quantity ?? 0),
                ]);
            }
        }

        return $rows;
    }

    public function metrics(Collection $rows, array $filters = []): array
    {
        $available = Precinto::query()
            ->whereIn('status', [Precinto::STATUS_AVAILABLE, Precinto::STATUS_IN_REGIONAL])
            ->when(!empty($filters['product_id']), fn ($query) => $query->where('product_id', $filters['product_id']))
            ->when(!empty($filters['city_id']), fn ($query) => $query->where('current_city_id', $filters['city_id']));

        return [
            'total_theoretical' => (int) $rows->sum('stock_theoretical'),
            'total_physical' => (int) $rows->sum(fn ($row) => (int) ($row->stock_physical ?? 0)),
            'total_purchases' => (int) $rows->sum('purchases'),
            'total_delivered' => (int) $rows->sum('outbound'),
            'total_pending_support' => (int) $rows->sum('pending_support'),
            'total_pending_regional' => (int) $rows->sum('pending_regional'),
            'total_seals_available' => (int) (clone $available)->count(),
            'total_warehouse_stock' => (int) (clone $available)
                ->where('status', Precinto::STATUS_AVAILABLE)
                ->where('storage_zone', Precinto::ZONE_BLOCKS)
                ->count(),
            'total_regional_stock' => (int) (clone $available)
                ->where('status', Precinto::STATUS_IN_REGIONAL)
                ->where('storage_zone', Precinto::ZONE_REGIONAL)
                ->count(),
            'total_transfers' => (int) $rows->sum('transfers_out'),
        ];
    }

    public function regionalMetrics(array $filters = []): array
    {
        $cityId = !empty($filters['city_id']) ? (int) $filters['city_id'] : null;

        $incoming = PrecintoMovement::query()
            ->where('role', PrecintoMovement::ROLE_REGIONAL)
            ->when($cityId, fn ($builder) => $builder->where('destination_city_id', $cityId))
            ->betweenDates($filters['from'] ?? null, $filters['to'] ?? null);

        // Salidas reales a cliente/placa. Los traslados entre regionales no cuentan
        // como salida de la regional: siguen siendo inventario en transito.
        $exits = PrecintoMovement::query()
            ->whereIn('role', [PrecintoMovement::ROLE_CLIENT, PrecintoMovement::ROLE_PLATE])
            ->whereNotNull('city_out_id')
            ->when($cityId, fn ($builder) => $builder->where('city_out_id', $cityId))
            ->betweenDates($filters['from'] ?? null, $filters['to'] ?? null);

        $available = Precinto::query()
            ->where('status', Precinto::STATUS_IN_REGIONAL)
            ->when($cityId, fn ($builder) => $builder->where('current_city_id', $cityId));

        return [
            'incoming' => (clone $incoming)->count(),
            // Pendiente de salida = ingreso regional cuyo precinto sigue fisicamente
            // en la regional (aun no se entrego a cliente/placa).
            'pending_receipt' => (clone $incoming)
                ->whereNull('city_out_id')
                ->whereHas('precinto', fn ($query) => $query->where('status', Precinto::STATUS_IN_REGIONAL))
                ->count(),
            'available' => (clone $available)->count(),
            'exits' => (clone $exits)->count(),
            'missing_documents' => (clone $exits)->where('support_returned', false)->count(),
            'complete_outputs' => (clone $exits)->where('support_returned', true)->count(),
        ];
    }

    public function regionalCategoryRows(Collection $rows): Collection
    {
        return $rows
            ->groupBy(fn ($row) => $row->city_id . '|' . $row->packaging_type)
            ->map(function (Collection $group) {
                $first = $group->first();
                $hasPhysicalCount = $group->contains(fn ($row) => $row->stock_physical !== null);

                return (object) [
                    'city_id' => $first->city_id,
                    'city_name' => $first->city_name,
                    'category' => $first->packaging_type === PrecintoProduct::PACKAGING_BOX ? 'Caja' : 'Bolsa',
                    'purchases' => (int) $group->sum('purchases'),
                    'entries' => (int) $group->sum('inbound'),
                    'outbound' => (int) $group->sum('outbound'),
                    'transfers_out' => (int) $group->sum('transfers_out'),
                    'stock_theoretical' => (int) $group->sum('stock_theoretical'),
                    'seals_available' => (int) $group->sum('seals_available'),
                    'stock_physical' => $hasPhysicalCount ? (int) $group->sum(fn ($row) => (int) ($row->stock_physical ?? 0)) : null,
                    'difference' => $hasPhysicalCount ? (int) $group->sum(fn ($row) => (int) ($row->difference ?? 0)) : null,
                    'pending_support' => (int) $group->sum('pending_support'),
                    'pending_regional' => (int) $group->sum('pending_regional'),
                ];
            })
            ->sortBy(fn ($row) => $row->city_name . '|' . $row->category)
            ->values();
    }

    public function referenceComparison(Collection $rows): array
    {
        $expected = config('precintos.reference_stock', []);
        $comparison = [];

        foreach ($expected as $productCode => $cities) {
            foreach ($cities as $cityName => $value) {
                $row = $rows->first(fn ($item) => $item->product_code === $productCode
                    && PrecintoNormalizer::cityKey($item->city_name) === PrecintoNormalizer::cityKey($cityName));

                $actual = $row?->stock_theoretical;
                $comparison[] = [
                    'product' => $productCode,
                    'city' => $cityName,
                    'expected' => $value,
                    'actual' => $actual,
                    'difference' => $actual === null ? null : (int) $actual - (int) $value,
                ];
            }
        }

        return $comparison;
    }

    public function movements(array $filters = [], int $perPage = 10): LengthAwarePaginator
    {
        return PrecintoMovement::query()
            ->with([
                'precinto:id,product_id,package_id,purchase_group_id,serial,serial_normalized,status,current_city_id,no_custody',
                'precinto.product:id,code,description,packaging_type',
                'precinto.package:id,name',
                'precinto.purchaseGroup:id,type,code',
                'requester:id,name',
                'originCity:city_id,city_name',
                'destinationCity:city_id,city_name',
                'cityOut:city_id,city_name',
                'customer:customer_id,name',
                'regionalReceivedBy:id,name',
                'vehicle:id,plate,driver',
            ])
            ->when(!empty($filters['product_id']), function ($query) use ($filters) {
                $query->whereHas('precinto', fn ($seal) => $seal->where('product_id', $filters['product_id']));
            })
            ->when(!empty($filters['city_id']), fn ($query) => $query->forCity((int) $filters['city_id']))
            ->when(!empty($filters['role']), fn ($query) => $query->where('role', $filters['role']))
            ->when(!empty($filters['roles']), fn ($query) => $query->whereIn('role', $filters['roles']))
            ->when(($filters['support'] ?? '') === 'PENDIENTE', fn ($query) => $query->where('support_returned', false))
            ->when(($filters['support'] ?? '') === 'COMPLETO', fn ($query) => $query->where('support_returned', true))
            ->when(!empty($filters['pending_regional']), fn ($query) => $query->pendingRegional())
            ->when(!empty($filters['customer_id']), fn ($query) => $query->where('customer_id', $filters['customer_id']))
            ->when(!empty($filters['search']), fn ($query) => $query->where(function ($subQuery) use ($filters) {
                $term = trim($filters['search']);
                $like = '%' . $term . '%';
                $subQuery->whereHas('precinto', fn ($seal) => $seal->where('serial', $term))
                    ->orWhereHas('precinto.purchaseGroup', fn ($group) => $group->where('code', 'like', $like));
            }))
            ->betweenDates($filters['from'] ?? null, $filters['to'] ?? null)
            ->orderByDesc('date')
            ->orderByDesc('id')
            ->paginate($perPage)
            ->withQueryString();
    }

    /**
     * Consolida el ciclo de cada precinto en una sola fila administrativa.
     */
    public function regionalTrace(array $filters = [], int $perPage = 10): LengthAwarePaginator
    {
        $movements = PrecintoMovement::query()
            ->with([
                'precinto:id,product_id,purchase_group_id,serial,serial_normalized,status,current_city_id',
                'precinto.product:id,code,description',
                'precinto.purchaseGroup:id,type,code',
                'originCity:city_id,city_name',
                'destinationCity:city_id,city_name',
                'cityOut:city_id,city_name',
                'customer:customer_id,name',
            ])
            ->when(!empty($filters['city_id']), fn ($query) => $query->forCity((int) $filters['city_id']))
            ->when(!empty($filters['search']), fn ($query) => $query->where(function ($subQuery) use ($filters) {
                $term = trim($filters['search']);
                $like = '%' . $term . '%';
                $subQuery->whereHas('precinto', fn ($seal) => $seal->where('serial', $term))
                    ->orWhereHas('precinto.purchaseGroup', fn ($group) => $group->where('code', 'like', $like));
            }))
            ->orderByDesc('date')
            ->orderByDesc('id')
            ->get();

        // Un serial es la unidad de trazabilidad, incluso si una carga antigua
        // dejó más de un registro interno para el mismo código.
        $damageReports = PrecintoDamageReport::query()
            ->with([
                'reporter:id,name',
                'precinto.purchaseGroup:id,type,code',
                'precinto.currentCity:city_id,city_name',
                'precinto.product:id,code,description',
            ])
            ->when(!empty($filters['city_id']), fn ($query) => $query->whereHas('precinto', fn ($seal) => $seal->where('current_city_id', $filters['city_id'])))
            ->when(!empty($filters['search']), fn ($query) => $query->where(function ($subQuery) use ($filters) {
                $term = trim($filters['search']);
                $like = '%' . $term . '%';
                $subQuery->where('serial', $term)
                    ->orWhereHas('precinto.purchaseGroup', fn ($group) => $group->where('code', 'like', $like));
            }))
            ->latest('reported_at')
            ->get()
            ->groupBy(fn ($report) => trim((string) $report->serial));

        $traces = $movements->groupBy(fn ($movement) => trim((string) ($movement->precinto?->serial ?: $movement->precinto_id)))->map(function (Collection $rows, $serialKey) use ($damageReports) {
            $eventKey = static fn ($movement) => ($movement->date?->format('Y-m-d') ?: '0000-00-00') . '-' . str_pad((string) $movement->id, 10, '0', STR_PAD_LEFT);
            $ordered = $rows->sortBy($eventKey)->values();
            $transfer = $ordered->where('role', PrecintoMovement::ROLE_REGIONAL)->last();
            $exits = $ordered->whereIn('role', [PrecintoMovement::ROLE_CLIENT, PrecintoMovement::ROLE_PLATE]);
            $exit = $exits->filter(fn ($movement) => !$transfer || $eventKey($movement) >= $eventKey($transfer))->last();
            $base = $exit ?: $transfer ?: $ordered->last();
            $damage = $damageReports->get((string) $base->precinto?->serial)?->first();
            $history = $ordered->map(function ($movement) {
                $date = $movement->date?->format('d/m/Y') ?: '-';
                if ($movement->role === PrecintoMovement::ROLE_REGIONAL) {
                    return $date . ' traslado ' . ($movement->originCity?->city_name ?: '-') . ' -> ' . ($movement->destinationCity?->city_name ?: '-');
                }

                return $date . ' salida ' . ($movement->customer?->name ?: $movement->vehicle_plate ?: '-');
            })->implode(' | ');
            if ($damage) {
                $history .= ($history !== '' ? ' | ' : '') . ($damage->reported_at?->format('d/m/Y H:i') ?: '-') . ' baja por ' . ($damage->is_lost ? 'pérdida/hurto' : 'daño') . ': ' . $damage->reason;
            }

            $sealStatus = $base->precinto?->status;
            $downStatus = $damage
                ? ($damage->is_lost ? 'Dado de baja por pérdida/hurto' : 'Dado de baja por daño')
                : (in_array($sealStatus, [Precinto::STATUS_DAMAGED, Precinto::STATUS_LOST], true)
                    ? $base->precinto->status_label
                    : null);

            return (object) [
                'precinto_id' => $base->precinto_id,
                'date' => $transfer?->date ?: $base->date,
                'precinto' => $base->precinto,
                'transfer' => $transfer,
                'exit' => $exit,
                'origin_city' => $transfer?->originCity ?: $exit?->originCity,
                'destination_city' => $transfer?->destinationCity ?: $exit?->cityOut ?: $exit?->destinationCity,
                'received_at' => $transfer?->regional_received_at,
                'received_by' => $transfer?->regionalReceivedBy,
                'customer' => $exit?->customer,
                'vehicle_plate' => $exit?->vehicle_plate,
                'support_file_path' => $exit?->support_file_path,
                'support_file_name' => $exit?->support_file_name,
                'acta_movement' => $exit ?: $transfer,
                'acta_file_path' => ($exit ?: $transfer)?->acta_file_path,
                'acta_file_name' => ($exit ?: $transfer)?->acta_file_name,
                'acta_pdf_file_path' => ($exit ?: $transfer)?->acta_pdf_file_path,
                'acta_pdf_file_name' => ($exit ?: $transfer)?->acta_pdf_file_name,
                'damage_report' => $damage,
                'history' => $history,
                'status' => $downStatus ?: ($exit
                    ? ($exit->support_returned ? 'Salida completa' : 'Falta documento')
                    : ($transfer?->regional_received_at ? 'Recibido en regional' : 'Pendiente de recibo')),
            ];
        })->sortByDesc(fn ($trace) => $trace->exit?->date ?: $trace->transfer?->date ?: $trace->date)->values();

        foreach ($damageReports as $serialKey => $reports) {
            if ($traces->contains(fn ($trace) => trim((string) $trace->precinto?->serial) === (string) $serialKey)) {
                continue;
            }

            $damage = $reports->first();
            $traces->push((object) [
                'precinto_id' => $damage->precinto_id,
                'date' => $damage->reported_at,
                'precinto' => $damage->precinto,
                'transfer' => null,
                'exit' => null,
                'origin_city' => $damage->precinto?->currentCity,
                'destination_city' => $damage->precinto?->currentCity,
                'received_at' => null,
                'received_by' => null,
                'customer' => null,
                'vehicle_plate' => null,
                'support_file_path' => null,
                'support_file_name' => null,
                'acta_movement' => null,
                'acta_file_path' => null,
                'acta_file_name' => null,
                'acta_pdf_file_path' => null,
                'acta_pdf_file_name' => null,
                'damage_report' => $damage,
                'history' => ($damage->reported_at?->format('d/m/Y H:i') ?: '-') . ' baja por ' . ($damage->is_lost ? 'pérdida/hurto' : 'daño') . ': ' . $damage->reason,
                'status' => $damage->is_lost ? 'Dado de baja por pérdida/hurto' : 'Dado de baja por daño',
            ]);
        }

        $traces = $traces->sortByDesc(fn ($trace) => $trace->exit?->date ?: $trace->transfer?->date ?: $trace->date)->values();
        $page = max(1, (int) ($filters['regional_page'] ?? 1));
        return new LengthAwarePaginator(
            $traces->forPage($page, $perPage)->values(),
            $traces->count(),
            $perPage,
            $page,
            ['path' => request()->url(), 'query' => request()->query(), 'pageName' => 'regional_page']
        );
    }

    public function pendingRegionalReceipts(array $filters = [], int $limit = 300): Collection
    {
        return PrecintoMovement::query()
            ->with([
                'precinto:id,purchase_group_id,serial,status',
                'precinto.purchaseGroup:id,code,type',
                'originCity:city_id,city_name',
                'destinationCity:city_id,city_name',
            ])
            ->where('role', PrecintoMovement::ROLE_REGIONAL)
            ->whereNull('regional_received_at')
            ->when(!empty($filters['city_id']), fn ($query) => $query->where('destination_city_id', $filters['city_id']))
            ->when(!empty($filters['search']), fn ($query) => $query->search($filters['search']))
            ->orderByDesc('date')
            ->orderByDesc('id')
            ->limit($limit)
            ->get();
    }

    /**
     * Inventario de bodega: solo precintos fisicamente presentes en una regional.
     * Se ordenan por la fecha de ingreso mas reciente (movimiento o alta del serial).
     */
    public function custody(array $filters = [], int $perPage = 10, string $pageName = 'groups_page'): LengthAwarePaginator
    {
        return $this->warehouseGroups($filters, $perPage, $pageName);
    }

    public function warehouseGroups(array $filters = [], int $perPage = 10, string $pageName = 'groups_page'): LengthAwarePaginator
    {
        return \App\Models\PrecintoPurchaseGroup::query()
            ->with([
                'purchase.product:id,code,description',
                'purchase.city:city_id,city_name',
                'seals' => fn ($query) => $query
                    ->where('status', Precinto::STATUS_AVAILABLE)
                    ->where('storage_zone', Precinto::ZONE_BLOCKS)
                    ->whereDoesntHave('movements', fn ($movement) => $movement
                        ->whereIn('role', [PrecintoMovement::ROLE_CLIENT, PrecintoMovement::ROLE_PLATE])
                        ->whereNotNull('city_out_id'))
                    ->orderBy('serial_normalized'),
            ])
            ->withCount(['seals as available_quantity' => fn ($query) => $query
                ->where('status', Precinto::STATUS_AVAILABLE)
                ->where('storage_zone', Precinto::ZONE_BLOCKS)
                ->whereDoesntHave('movements', fn ($movement) => $movement
                    ->whereIn('role', [PrecintoMovement::ROLE_CLIENT, PrecintoMovement::ROLE_PLATE])
                    ->whereNotNull('city_out_id'))])
            ->where('status', 'CERRADA')
            ->whereHas('seals', fn ($query) => $query
                ->where('status', Precinto::STATUS_AVAILABLE)
                ->where('storage_zone', Precinto::ZONE_BLOCKS)
                ->whereDoesntHave('movements', fn ($movement) => $movement
                    ->whereIn('role', [PrecintoMovement::ROLE_CLIENT, PrecintoMovement::ROLE_PLATE])
                    ->whereNotNull('city_out_id')))
            ->when(!empty($filters['city_id']), fn ($query) => $query->whereHas('purchase', fn ($purchase) => $purchase->where('city_id', $filters['city_id'])))
            ->orderByDesc('id')
            ->paginate($perPage, ['*'], $pageName)
            ->withQueryString();
    }

    /**
     * Salidas ya entregadas que todavia no tienen documento de soporte.
     * Se usa en el modal de carga de documentos de la regional.
     */
    public function supportPendingMovements(array $filters = [], int $limit = 300): Collection
    {
        return PrecintoMovement::query()
            ->with([
                'precinto:id,product_id,purchase_group_id,serial,serial_normalized,status,current_city_id',
                'precinto.product:id,code,description',
                'precinto.purchaseGroup:id,type,code',
                'originCity:city_id,city_name',
                'destinationCity:city_id,city_name',
                'cityOut:city_id,city_name',
                'customer:customer_id,name',
                'vehicle:id,plate,driver',
            ])
            ->whereNotNull('city_out_id')
            ->where('support_returned', false)
            ->when(!empty($filters['city_id']), fn ($query) => $query->where('city_out_id', $filters['city_id']))
            ->when(!empty($filters['search']), fn ($query) => $query->search($filters['search']))
            ->orderByDesc('date')
            ->orderByDesc('id')
            ->limit($limit)
            ->get();
    }

    public function blockedGroups(array $filters = [], int $perPage = 10): LengthAwarePaginator
    {
        return \App\Models\PrecintoPurchaseGroup::query()
            ->with(['purchase.product:id,code,description', 'purchase.city:city_id,city_name'])
            ->withCount(['seals as available_quantity' => fn ($query) => $query
                ->where('status', Precinto::STATUS_AVAILABLE)
                ->where('storage_zone', Precinto::ZONE_BLOCKS)])
            ->when(!empty($filters['city_id']), fn ($query) => $query->whereHas('purchase', fn ($purchase) => $purchase->where('city_id', $filters['city_id'])))
            ->where('status', 'ABIERTA')
            ->whereHas('purchase', fn ($purchase) => $purchase->where('status', 'CERRADA'))
            ->orderByDesc('id')
            ->paginate($perPage)
            ->withQueryString();
    }

    public function purchases(array $filters = [], int $perPage = 10): LengthAwarePaginator
    {
        return PrecintoPurchase::query()
            ->with(['product:id,code,description', 'city:city_id,city_name', 'creator:id,name', 'groups'])
            ->when(!empty($filters['product_id']), fn ($query) => $query->where('product_id', $filters['product_id']))
            ->when(!empty($filters['city_id']), fn ($query) => $query->where('city_id', $filters['city_id']))
            ->betweenDates($filters['from'] ?? null, $filters['to'] ?? null)
            ->orderByDesc('date')
            ->orderByDesc('id')
            ->paginate($perPage)
            ->withQueryString();
    }

    public function latestCount(int $productId, int $cityId): ?PrecintoCount
    {
        return PrecintoCount::query()
            ->where('product_id', $productId)
            ->where('city_id', $cityId)
            ->orderByDesc('date')
            ->orderByDesc('id')
            ->first();
    }

    private function latestCounts(): Collection
    {
        $latest = DB::table('precinto_counts')
            ->selectRaw('product_id, city_id, MAX(date) as max_date')
            ->groupBy('product_id', 'city_id');

        return DB::table('precinto_counts as c')
            ->joinSub($latest, 'l', function ($join) {
                $join->on('l.product_id', '=', 'c.product_id')
                    ->on('l.city_id', '=', 'c.city_id')
                    ->on('l.max_date', '=', 'c.date');
            })
            ->selectRaw('c.product_id, c.city_id, c.quantity')
            ->get()
            ->keyBy(fn ($row) => $row->product_id . '|' . $row->city_id);
    }
}
