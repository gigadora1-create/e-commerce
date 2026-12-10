<?php

namespace Tests\Feature;

use App\Models\City;
use App\Models\Customer;
use App\Models\PrecintoMovement;
use App\Models\PrecintoProduct;
use App\Models\PrecintoPurchaseGroup;
use App\Models\User;
use App\Services\Precintos\PrecintoMovementService;
use App\Services\Precintos\PrecintoActaService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Str;
use Illuminate\Support\Facades\Storage;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class PrecintoRegionalTest extends TestCase
{
    use DatabaseTransactions;

    public function test_group_seals_endpoint_lists_only_seals_of_the_user_regional(): void
    {
        [$product, $city] = $this->context('MEDELLIN');
        $service = app(PrecintoMovementService::class);
        $first = $this->randomSerial();
        $second = (string) ((int) $first + 1);

        $purchase = $service->registerPurchase([
            'product_id' => $product->id,
            'packaging_type' => PrecintoProduct::PACKAGING_BAG,
            'city_id' => $city->city_name,
            'date' => now()->toDateString(),
            'type' => 'COMPRA',
            'groups' => [
                ['type' => 'BOLSA', 'code' => 'BS-TEST', 'serials' => $first . "\n" . $second],
            ],
        ]);

        $group = PrecintoPurchaseGroup::query()
            ->where('purchase_id', $purchase->id)
            ->firstOrFail();

        $user = $this->userWithRegional($city->city_name, ['precintos.ver']);

        $this->actingAs($user)->withSession(['two_factor_verified' => true])
            ->getJson(route('precintos.groups.seals', [
                'group' => $group->id,
                'role' => PrecintoMovement::ROLE_REGIONAL,
                'origin_city_id' => $city->city_name,
            ]))
            ->assertOk()
            ->assertJsonPath('count', 2)
            ->assertJsonFragment(['serial' => $first])
            ->assertJsonFragment(['serial' => $second]);
    }

    public function test_regional_user_can_download_a_regional_transfer_acta(): void
    {
        [$product, $regional] = $this->context('CALI_' . Str::upper(Str::random(5)));
        $mainCity = City::query()->firstOrCreate(
            ['city_name' => config('precintos.main_city', 'BOGOTA')],
            ['city_store' => 'BODEGA PRINCIPAL']
        );
        $service = app(PrecintoMovementService::class);
        $serial = $this->randomSerial();
        $purchase = $service->registerPurchase([
            'product_id' => $product->id,
            'city_id' => $mainCity->city_name,
            'date' => now()->toDateString(),
            'type' => 'COMPRA',
            'groups' => [['type' => 'BOLSA', 'code' => 'BS-' . Str::upper(Str::random(5)), 'serials' => $serial]],
        ]);
        $group = PrecintoPurchaseGroup::query()->where('purchase_id', $purchase->id)->firstOrFail();
        $purchase->update(['status' => 'CERRADA']);
        $group->update(['status' => 'CERRADA']);
        $movements = $service->transferGroup($group->id, [
            'origin_city_id' => $mainCity->city_name,
            'destination_city_id' => $regional->city_name,
            'requester_name' => 'DESCARGA ACTA',
            'date' => now()->toDateString(),
        ]);
        $acta = app(PrecintoActaService::class)->generate($movements);
        $user = $this->userWithRegional($regional->city_name, ['precintos.ver']);

        try {
            $this->actingAs($user)->withSession(['two_factor_verified' => true])
                ->get(route('precintos.acta.download', $movements->first()))
                ->assertOk()
                ->assertHeader('content-type', 'application/vnd.openxmlformats-officedocument.wordprocessingml.document')
                ->assertHeader('content-disposition');
        } finally {
            Storage::disk('public')->delete($acta['path']);
            Storage::disk('public')->delete($acta['pdf_path']);
        }
    }

    public function test_regional_user_cannot_attach_a_document_to_another_regional_exit(): void
    {
        [$product, $city] = $this->context('MEDELLIN');
        $service = app(PrecintoMovementService::class);
        $serial = $this->randomSerial();

        $service->registerPurchase([
            'product_id' => $product->id,
            'city_id' => $city->city_name,
            'date' => now()->toDateString(),
            'type' => 'COMPRA',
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

        $other = City::query()->firstOrCreate(
            ['city_name' => 'CALI'],
            ['city_store' => 'BODEGA CALI']
        );

        $user = $this->userWithRegional($other->city_name, ['precintos.salida_regional']);

        $this->actingAs($user)->withSession(['two_factor_verified' => true])
            ->post(route('precintos.support'), [
                'movement_ids' => [$movements->first()->id],
                'support_date' => now()->toDateString(),
                'support_file' => UploadedFile::fake()->create('soporte.pdf', 100, 'application/pdf'),
            ])
            ->assertSessionHasErrors('movement_ids');

        $this->assertFalse($movements->first()->fresh()->support_returned);
    }

    public function test_regional_user_can_group_exits_under_one_document(): void
    {
        [$product, $city] = $this->context('MEDELLIN');
        $service = app(PrecintoMovementService::class);
        $first = $this->randomSerial();
        $second = (string) ((int) $first + 1);

        $service->registerPurchase([
            'product_id' => $product->id,
            'city_id' => $city->city_name,
            'date' => now()->toDateString(),
            'type' => 'COMPRA',
            'quantity' => 2,
            'serial_from' => $first,
            'serial_to' => $second,
        ]);

        $movements = $service->registerExit([
            'product_id' => $product->id,
            'origin_city_id' => $city->city_name,
            'role' => PrecintoMovement::ROLE_CLIENT,
            'customer_id' => $this->customer()->customer_id,
            'date' => now()->toDateString(),
            'serials' => $first . ',' . $second,
        ]);

        $user = $this->userWithRegional($city->city_name, ['precintos.salida_regional']);

        $this->actingAs($user)->withSession(['two_factor_verified' => true])
            ->post(route('precintos.support'), [
                'movement_ids' => $movements->pluck('id')->all(),
                'support_date' => now()->toDateString(),
                'support_file' => UploadedFile::fake()->create('soporte.pdf', 100, 'application/pdf'),
            ])
            ->assertRedirect();

        $fresh = PrecintoMovement::query()->whereIn('id', $movements->pluck('id'))->get();

        $this->assertTrue($fresh->every(fn (PrecintoMovement $movement) => $movement->support_returned));
        $this->assertSame(1, $fresh->pluck('support_file_path')->unique()->filter()->count());
    }

    public function test_regional_transfer_then_exit_updates_regional_metrics_and_support(): void
    {
        [$product, $regional] = $this->context('MEDELLIN_' . Str::upper(Str::random(5)));
        $mainCity = City::query()->firstOrCreate(
            ['city_name' => config('precintos.main_city', 'BOGOTA')],
            ['city_store' => 'BODEGA PRINCIPAL']
        );
        $service = app(PrecintoMovementService::class);
        $first = $this->randomSerial();
        $second = (string) ((int) $first + 1);

        $purchase = $service->registerPurchase([
            'product_id' => $product->id,
            'city_id' => $mainCity->city_name,
            'date' => now()->toDateString(),
            'type' => 'COMPRA',
            'groups' => [
                ['type' => 'BOLSA', 'code' => 'BS-' . Str::upper(Str::random(5)), 'serials' => $first . "\n" . $second],
            ],
        ]);

        $group = PrecintoPurchaseGroup::query()->where('purchase_id', $purchase->id)->firstOrFail();

        $purchase->update(['status' => 'CERRADA']);
        $purchase->groups()->update(['status' => 'CERRADA']);

        $service->transferGroup($group->id, [
            'origin_city_id' => $mainCity->city_name,
            'destination_city_id' => $regional->city_name,
            'requester_name' => 'TRASLADO PRUEBA',
            'date' => now()->toDateString(),
        ]);

        $stock = app(\App\Services\Precintos\PrecintoStockService::class);
        $metrics = $stock->regionalMetrics(['city_id' => $regional->city_id]);

        $this->assertSame(2, $metrics['incoming']);
        $this->assertSame(2, $metrics['pending_receipt']);
        $this->assertSame(2, $metrics['available']);
        $this->assertSame(0, $metrics['exits']);

        $user = $this->userWithRegional($regional->city_name, ['precintos.salida_regional']);

        $this->actingAs($user)->withSession(['two_factor_verified' => true])
            ->post(route('precintos.exits.store'), [
                'product_id' => $product->id,
                'purchase_group_id' => $group->id,
                // Intento de origen manipulado: el servidor debe forzar la regional del usuario.
                'origin_city_id' => $mainCity->city_name,
                'role' => PrecintoMovement::ROLE_CLIENT,
                'customer_id' => $this->customer()->customer_id,
                'date' => now()->toDateString(),
                'serials' => $first . "\n" . $second,
            ])
            ->assertRedirect(route('precintos.regional'));

        $this->assertSame(
            2,
            PrecintoMovement::query()
                ->whereIn('role', [PrecintoMovement::ROLE_CLIENT, PrecintoMovement::ROLE_PLATE])
                ->where('origin_city_id', $regional->city_id)
                ->count()
        );

        $this->assertSame(
            2,
            \App\Models\Precinto::query()
                ->whereIn('serial_normalized', [$first, $second])
                ->where('status', \App\Models\Precinto::STATUS_DISPATCHED)
                ->count()
        );

        $metrics = $stock->regionalMetrics(['city_id' => $regional->city_id]);
        $this->assertSame(2, $metrics['incoming']);
        $this->assertSame(0, $metrics['pending_receipt']);
        $this->assertSame(0, $metrics['available']);
        $this->assertSame(2, $metrics['exits']);
        $this->assertSame(2, $metrics['missing_documents']);

        $exitMovements = PrecintoMovement::query()
            ->whereIn('role', [PrecintoMovement::ROLE_CLIENT, PrecintoMovement::ROLE_PLATE])
            ->where('city_out_id', $regional->city_id)
            ->get();

        $this->assertCount(2, $exitMovements);

        $this->actingAs($user)->withSession(['two_factor_verified' => true])
            ->post(route('precintos.support'), [
                'movement_ids' => $exitMovements->pluck('id')->all(),
                'support_date' => now()->toDateString(),
                'support_file' => UploadedFile::fake()->create('soporte.pdf', 100, 'application/pdf'),
            ])
            ->assertRedirect();

        $metrics = $stock->regionalMetrics(['city_id' => $regional->city_id]);
        $this->assertSame(0, $metrics['missing_documents']);
        $this->assertSame(2, $metrics['complete_outputs']);
    }

    public function test_regional_page_only_lists_movements_of_the_user_regional(): void
    {
        [$product, $regional] = $this->context('MEDELLIN');
        $other = City::query()->firstOrCreate(
            ['city_name' => 'CALI'],
            ['city_store' => 'BODEGA CALI']
        );
        $service = app(PrecintoMovementService::class);

        foreach ([$regional, $other] as $city) {
            $serial = $this->randomSerial();
            $service->registerPurchase([
                'product_id' => $product->id,
                'city_id' => $city->city_name,
                'date' => now()->toDateString(),
                'type' => 'COMPRA',
                'quantity' => 1,
                'serial_from' => $serial,
                'serial_to' => $serial,
            ]);
            $service->registerExit([
                'product_id' => $product->id,
                'origin_city_id' => $city->city_name,
                'role' => PrecintoMovement::ROLE_CLIENT,
                'customer_id' => $this->customer()->customer_id,
                'date' => now()->toDateString(),
                'serials' => $serial,
            ]);
        }

        $user = $this->userWithRegional($regional->city_name, ['precintos.ver', 'precintos.salida_regional']);

        $response = $this->actingAs($user)->withSession(['two_factor_verified' => true])
            ->get(route('precintos.regional'));

        $response->assertOk();
        $response->assertSee($regional->city_name);
        $response->assertDontSee('BODEGA CALI');
    }

    public function test_regional_user_can_audit_received_transfers(): void
    {
        [$product, $regional] = $this->context('CALI_' . Str::upper(Str::random(5)));
        $mainCity = City::query()->firstOrCreate(
            ['city_name' => config('precintos.main_city', 'BOGOTA')],
            ['city_store' => 'BODEGA PRINCIPAL']
        );
        $service = app(PrecintoMovementService::class);
        $serial = $this->randomSerial();
        $purchase = $service->registerPurchase([
            'product_id' => $product->id,
            'city_id' => $mainCity->city_name,
            'date' => now()->toDateString(),
            'type' => 'COMPRA',
            'groups' => [['type' => 'BOLSA', 'code' => 'BS-' . Str::upper(Str::random(5)), 'serials' => $serial]],
        ]);
        $group = PrecintoPurchaseGroup::query()->where('purchase_id', $purchase->id)->firstOrFail();
        $purchase->update(['status' => 'CERRADA']);
        $group->update(['status' => 'CERRADA']);
        $service->transferGroup($group->id, [
            'origin_city_id' => $mainCity->city_name,
            'destination_city_id' => $regional->city_name,
            'requester_name' => 'AUDITORIA PRUEBA',
            'date' => now()->toDateString(),
        ]);

        $user = $this->userWithRegional($regional->city_name, ['precintos.salida_regional']);
        $movement = PrecintoMovement::query()->where('role', PrecintoMovement::ROLE_REGIONAL)->latest('id')->firstOrFail();

        $this->actingAs($user)->withSession(['two_factor_verified' => true])
            ->post(route('precintos.regional.receive'), [
                'movement_ids' => [$movement->id],
                'received_date' => now()->toDateString(),
            ])
            ->assertRedirect()
            ->assertSessionHas('success');

        $movement->refresh();
        $this->assertSame($user->id, (int) $movement->regional_received_by);
        $this->assertNotNull($movement->regional_received_at);
    }

    private function context(string $cityName): array
    {
        $suffix = Str::upper(Str::random(6));

        $product = PrecintoProduct::query()->firstOrCreate(
            ['code' => 'P_REG_' . $suffix],
            [
                'description' => 'PRECINTO REGIONAL DE PRUEBA',
                'packaging_type' => PrecintoProduct::PACKAGING_BAG,
                'is_active' => true,
            ]
        );

        $city = City::query()->firstOrCreate(
            ['city_name' => $cityName],
            ['city_store' => 'BODEGA ' . $cityName]
        );

        return [$product, $city];
    }

    private function userWithRegional(string $regional, array $permissions): User
    {
        $user = User::factory()->create([
            'regional' => $regional,
            'two_factor_enabled' => false,
        ]);

        $role = Role::findOrCreate('PRECINTOS_REGIONAL_' . Str::upper(Str::random(6)), 'web');
        $role->syncPermissions(collect($permissions)
            ->map(fn (string $name) => Permission::findOrCreate($name, 'web')));
        $user->syncRoles([$role]);

        return $user->fresh();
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
}
