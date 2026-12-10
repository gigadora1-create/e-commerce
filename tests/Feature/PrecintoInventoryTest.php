<?php

namespace Tests\Feature;

use App\Models\City;
use App\Models\Customer;
use App\Models\Precinto;
use App\Models\PrecintoMovement;
use App\Models\PrecintoPackage;
use App\Models\PrecintoProduct;
use App\Models\User;
use App\Services\Precintos\PrecintoMovementService;
use App\Services\Precintos\PrecintoNormalizer;
use App\Services\Precintos\PrecintoStockService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class PrecintoInventoryTest extends TestCase
{
    use DatabaseTransactions;

    public function test_purchase_generates_unique_seals_and_is_idempotent(): void
    {
        [$product, $package, $city] = $this->context();
        $service = app(PrecintoMovementService::class);
        $serialFrom = $this->randomSerial();
        $serialTo = (string) ((int) $serialFrom + 2);

        $payload = [
            'product_id' => $product->id,
            'package_id' => $package->id,
            'city_id' => $city->city_name,
            'date' => now()->toDateString(),
            'type' => 'COMPRA',
            'quantity' => 3,
            'serial_from' => $serialFrom,
            'serial_to' => $serialTo,
            'notes' => 'Prueba ' . $serialFrom,
        ];

        $purchase = $service->registerPurchase($payload);

        $this->assertSame(1, \App\Models\PrecintoPurchase::query()->where('product_id', $product->id)->count());
        $this->assertSame(3, Precinto::query()
            ->where('product_id', $product->id)
            ->whereIn('serial_normalized', [
                PrecintoNormalizer::serial($serialFrom),
                PrecintoNormalizer::serial((string) ((int) $serialFrom + 1)),
                PrecintoNormalizer::serial($serialTo),
            ])
            ->count());

        $duplicate = $service->registerPurchase($payload);

        $this->assertSame($purchase->id, $duplicate->id);
        $this->assertSame(1, \App\Models\PrecintoPurchase::query()->where('product_id', $product->id)->count());
    }

    public function test_grouped_purchase_assigns_each_seal_to_a_physical_container(): void
    {
        [$product, $package, $city] = $this->context();
        $service = app(PrecintoMovementService::class);
        $first = $this->randomSerial();
        $second = (string) ((int) $first + 1);
        $third = (string) ((int) $first + 2);

        $purchase = $service->registerPurchase([
            'product_id' => $product->id,
            'packaging_type' => PrecintoProduct::PACKAGING_BAG,
            'city_id' => $city->city_name,
            'date' => now()->toDateString(),
            'type' => 'COMPRA',
            'groups' => [
                ['type' => 'BOLSA', 'code' => 'BS-001', 'serials' => $first],
                ['type' => 'BOLSA', 'code' => 'BS-002', 'serials' => $second . "\n" . $third],
            ],
        ]);

        $this->assertCount(2, $purchase->groups()->get());
        $this->assertSame(3, (int) $purchase->groups()->sum('quantity'));
        $this->assertSame(3, Precinto::query()->where('product_id', $product->id)->whereNotNull('purchase_group_id')->where('storage_zone', Precinto::ZONE_BLOCKS)->count());
    }

    public function test_client_exit_deducts_origin_stock_and_marks_seal_dispatched(): void
    {
        [$product, $package, $city] = $this->context();
        $service = app(PrecintoMovementService::class);
        $stock = app(PrecintoStockService::class);
        $serial = $this->randomSerial();

        $service->registerPurchase([
            'product_id' => $product->id,
            'package_id' => $package->id,
            'city_id' => $city->city_name,
            'date' => now()->toDateString(),
            'quantity' => 1,
            'serial_from' => $serial,
            'serial_to' => $serial,
            'notes' => 'Salida cliente ' . $serial,
        ]);

        $customer = $this->customer();

        $before = $this->stockFor($stock, $product->id, $city->city_id);

        $service->registerExit([
            'product_id' => $product->id,
            'origin_city_id' => $city->city_name,
            'role' => PrecintoMovement::ROLE_CLIENT,
            'customer_id' => $customer->customer_id,
            'date' => now()->toDateString(),
            'serials' => $serial,
            'support_returned' => false,
        ]);

        $after = $this->stockFor($stock, $product->id, $city->city_id);

        $this->assertSame($before['stock'] - 1, $after['stock']);

        $seal = Precinto::query()
            ->where('product_id', $product->id)
            ->where('serial_normalized', PrecintoNormalizer::serial($serial))
            ->firstOrFail();

        $this->assertSame(Precinto::STATUS_DISPATCHED, $seal->status);
        $this->assertSame(1, PrecintoMovement::query()->where('precinto_id', $seal->id)->count());
    }

    public function test_regional_transfer_stays_in_destination_until_delivery(): void
    {
        [$product, $package, $main] = $this->context();
        $service = app(PrecintoMovementService::class);
        $stock = app(PrecintoStockService::class);

        $destination = City::create([
            'city_name' => 'REGIONAL TEST ' . Str::upper(Str::random(6)),
            'city_store' => 'BODEGA TEST ' . Str::upper(Str::random(6)),
        ]);

        $serialFrom = $this->randomSerial();
        $serialTo = (string) ((int) $serialFrom + 1);

        $service->registerPurchase([
            'product_id' => $product->id,
            'package_id' => $package->id,
            'city_id' => $main->city_name,
            'date' => now()->toDateString(),
            'quantity' => 2,
            'serial_from' => $serialFrom,
            'serial_to' => $serialTo,
            'notes' => 'Traslado ' . $serialFrom,
        ]);

        $mainBefore = $this->stockFor($stock, $product->id, $main->city_id);
        $destinationBefore = $this->stockFor($stock, $product->id, $destination->city_id);

        $movements = $service->registerExit([
            'product_id' => $product->id,
            'origin_city_id' => $main->city_name,
            'destination_city_id' => $destination->city_name,
            'role' => PrecintoMovement::ROLE_REGIONAL,
            'date' => now()->toDateString(),
            'serials' => $serialFrom . ',' . $serialTo,
        ]);

        $this->assertCount(2, $movements);
        $this->assertTrue($movements->every(fn (PrecintoMovement $movement) => $movement->city_out_id === null));

        $mainAfterTransfer = $this->stockFor($stock, $product->id, $main->city_id);
        $destinationAfterTransfer = $this->stockFor($stock, $product->id, $destination->city_id);

        $this->assertSame($mainBefore['stock'] - 2, $mainAfterTransfer['stock']);
        $this->assertSame($destinationBefore['stock'] + 2, $destinationAfterTransfer['stock']);

        $service->registerExit([
            'product_id' => $product->id,
            'origin_city_id' => $destination->city_name,
            'role' => PrecintoMovement::ROLE_CLIENT,
            'customer_id' => $this->customer()->customer_id,
            'date' => now()->toDateString(),
            'serials' => $serialFrom . ',' . $serialTo,
        ]);

        $destinationAfterDelivery = $this->stockFor($stock, $product->id, $destination->city_id);

        $this->assertSame($destinationBefore['stock'], $destinationAfterDelivery['stock']);
    }

    public function test_bogota_can_transfer_to_bogota_as_a_regional_movement(): void
    {
        [$product, $package, $main] = $this->context();
        $service = app(PrecintoMovementService::class);
        $serial = $this->randomSerial();

        $service->registerPurchase([
            'product_id' => $product->id,
            'package_id' => $package->id,
            'city_id' => $main->city_name,
            'date' => now()->toDateString(),
            'quantity' => 1,
            'serial_from' => $serial,
            'serial_to' => $serial,
        ]);

        $movements = $service->registerExit([
            'product_id' => $product->id,
            'origin_city_id' => $main->city_name,
            'destination_city_id' => $main->city_name,
            'requester_name' => 'Solicitante Bogota',
            'role' => PrecintoMovement::ROLE_REGIONAL,
            'date' => now()->toDateString(),
            'serials' => $serial,
        ]);

        $this->assertCount(1, $movements);
        $this->assertSame('Solicitante Bogota', $movements->first()->requester_name);
        $this->assertSame(Precinto::STATUS_IN_REGIONAL, $movements->first()->precinto->fresh()->status);
        $this->assertSame($main->city_id, $movements->first()->precinto->fresh()->current_city_id);
    }

    public function test_regional_output_accepts_a_seal_received_in_the_regional(): void
    {
        [$product, $package, $main] = $this->context();
        $service = app(PrecintoMovementService::class);
        $destination = City::create([
            'city_name' => 'MEDELLIN TEST ' . Str::upper(Str::random(6)),
            'city_store' => 'BODEGA TEST ' . Str::upper(Str::random(6)),
        ]);
        $serial = $this->randomSerial();

        $service->registerPurchase([
            'product_id' => $product->id,
            'package_id' => $package->id,
            'city_id' => $main->city_name,
            'date' => now()->toDateString(),
            'quantity' => 1,
            'serial_from' => $serial,
            'serial_to' => $serial,
        ]);
        $service->registerExit([
            'product_id' => $product->id,
            'origin_city_id' => $main->city_name,
            'destination_city_id' => $destination->city_name,
            'role' => PrecintoMovement::ROLE_REGIONAL,
            'date' => now()->toDateString(),
            'serials' => $serial,
        ]);

        $customer = $this->customer();
        $created = $service->registerExit([
            'product_id' => $product->id,
            'origin_city_id' => $destination->city_name,
            'role' => PrecintoMovement::ROLE_CLIENT,
            'customer_id' => $customer->customer_id,
            'date' => now()->toDateString(),
            'serials' => $serial,
        ]);

        $this->assertCount(1, $created);
        $this->assertSame(Precinto::STATUS_DISPATCHED, $created->first()->precinto->fresh()->status);
    }

    public function test_exit_rolls_back_when_a_serial_is_not_available(): void
    {
        [$product, $package, $city] = $this->context();
        $service = app(PrecintoMovementService::class);
        $serial = $this->randomSerial();

        $service->registerPurchase([
            'product_id' => $product->id,
            'package_id' => $package->id,
            'city_id' => $city->city_name,
            'date' => now()->toDateString(),
            'quantity' => 1,
            'serial_from' => $serial,
            'serial_to' => $serial,
        ]);

        $before = PrecintoMovement::query()->count();

        try {
            $service->registerExit([
                'product_id' => $product->id,
                'origin_city_id' => $city->city_name,
                'role' => PrecintoMovement::ROLE_CLIENT,
                'customer_id' => $this->customer()->customer_id,
                'date' => now()->toDateString(),
                'serials' => $serial . ',' . $this->randomSerial(),
            ]);
            $this->fail('Se esperaba una excepcion por serial inexistente.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('serials', $exception->errors());
        }

        $this->assertSame($before, PrecintoMovement::query()->count());
    }

    public function test_support_can_be_marked_as_received(): void
    {
        [$product, $package, $city] = $this->context();
        $service = app(PrecintoMovementService::class);
        $serial = $this->randomSerial();

        $service->registerPurchase([
            'product_id' => $product->id,
            'package_id' => $package->id,
            'city_id' => $city->city_name,
            'date' => now()->toDateString(),
            'quantity' => 1,
            'serial_from' => $serial,
            'serial_to' => $serial,
        ]);

        $movements = $service->registerExit([
            'product_id' => $product->id,
            'origin_city_id' => $city->city_name,
            'role' => PrecintoMovement::ROLE_CLIENT,
            'customer_id' => $this->customer()->customer_id,
            'date' => now()->toDateString(),
            'serials' => $serial,
        ]);

        $this->assertFalse($movements->first()->support_returned);
        $this->assertSame('BLOQUEO', $movements->first()->state);

        $service->markSupportReceived($movements->pluck('id')->all(), now()->toDateString());

        $this->assertTrue($movements->first()->fresh()->support_returned);
        $this->assertSame('EFECTUADO', $movements->first()->fresh()->state);
    }

    public function test_serial_normalization_accepts_prefixed_values(): void
    {
        $this->assertSame('7723', PrecintoNormalizer::serial('A7723'));
        $this->assertSame('1372701', PrecintoNormalizer::serial('B1372701'));
        $this->assertSame('1627077', PrecintoNormalizer::serial(' j1627077 '));
    }

    public function test_module_requires_permission(): void
    {
        $user = User::factory()->create(['two_factor_enabled' => false]);

        $this->actingAs($user)->withSession(['two_factor_verified' => true])
            ->get(route('precintos.index'))
            ->assertForbidden();

        $role = Role::findOrCreate('PRECINTOS_VIEW_TEST', 'web');
        $role->syncPermissions([Permission::findOrCreate('precintos.ver', 'web')]);
        $user->syncRoles([$role]);

        $this->actingAs($user->fresh())->withSession(['two_factor_verified' => true])
            ->get(route('precintos.index'))
            ->assertOk()
            ->assertViewIs('precintos.index');
    }

    private function context(): array
    {
        $suffix = Str::upper(Str::random(6));

        $product = PrecintoProduct::query()->firstOrCreate(
            ['code' => 'P_TEST_' . $suffix],
            [
                'description' => 'PRECINTO DE PRUEBA',
                'packaging_type' => PrecintoProduct::PACKAGING_BAG,
                'is_active' => true,
            ]
        );

        $package = PrecintoPackage::query()->firstOrCreate(
            ['product_id' => $product->id, 'name' => 'BOLSA_1'],
            ['is_active' => true]
        );

        $city = City::query()->firstOrCreate(
            ['city_name' => config('precintos.main_city', 'BOGOTA')],
            ['city_store' => 'BODEGA PRINCIPAL']
        );

        return [$product, $package, $city];
    }

    private function customer(): Customer
    {
        return Customer::create([
            'name' => 'CLIENTE PRECINTO ' . Str::upper(Str::random(6)),
            'email' => '',
            'phone' => '',
            'address' => '',
            'city_id' => null,
            'is_warehouse_client' => false,
        ]);
    }

    private function randomSerial(): string
    {
        return (string) random_int(7000000, 7999999);
    }

    private function stockFor(PrecintoStockService $stock, int $productId, int $cityId): array
    {
        $row = $stock->rows(['city_id' => $cityId])
            ->first(fn ($item) => (int) $item->product_id === $productId && (int) $item->city_id === $cityId);

        return ['stock' => (int) ($row->stock_theoretical ?? 0)];
    }
}
