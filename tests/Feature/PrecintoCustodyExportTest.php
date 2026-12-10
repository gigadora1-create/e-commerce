<?php

namespace Tests\Feature;

use App\Models\City;
use App\Models\Customer;
use App\Models\PrecintoMovement;
use App\Models\PrecintoProduct;
use App\Models\User;
use App\Services\Precintos\PrecintoMovementService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class PrecintoCustodyExportTest extends TestCase
{
    use DatabaseTransactions;

    public function test_custody_export_filters_by_regional_product_and_package(): void
    {
        [$product, $city, $groupA, $groupB, $serialA, $serialB] = $this->inventoryContext();

        $response = $this->authorizedUser()
            ->get(route('precintos.custody.export', [
                'city_id' => $city->city_id,
                'product_id' => $product->id,
                'purchase_group_id' => $groupA->id,
            ]))
            ->assertOk();

        $this->assertStringContainsString('text/csv', (string) $response->headers->get('content-type'));

        $content = $response->streamedContent();
        $this->assertStringContainsString('Regional actual', $content);
        $this->assertStringContainsString($serialA, $content);
        $this->assertStringNotContainsString($serialB, $content);
        $this->assertStringContainsString($groupA->code, $content);
    }

    public function test_custody_export_can_filter_by_client_of_the_last_movement(): void
    {
        [$product, $city, $groupA, $groupB, $serialA, $serialB] = $this->inventoryContext();
        $customer = $this->customer();
        $regional = City::query()->create([
            'city_name' => 'EXPORT REGIONAL ' . Str::upper(Str::random(6)),
            'city_store' => 'BODEGA EXPORT',
        ]);
        $service = app(PrecintoMovementService::class);

        // Primero se traslada el precinto a una regional y luego se entrega al cliente.
        $service->registerExit([
            'product_id' => $product->id,
            'origin_city_id' => $city->city_name,
            'destination_city_id' => $regional->city_name,
            'role' => PrecintoMovement::ROLE_REGIONAL,
            'date' => now()->toDateString(),
            'serials' => $serialA,
        ]);

        $service->registerExit([
            'product_id' => $product->id,
            'origin_city_id' => $regional->city_name,
            'role' => PrecintoMovement::ROLE_CLIENT,
            'customer_id' => $customer->customer_id,
            'date' => now()->toDateString(),
            'serials' => $serialA,
            'support_returned' => false,
        ]);

        $response = $this->authorizedUser()
            ->get(route('precintos.custody.export', [
                'city_id' => $regional->city_id,
                'customer_id' => $customer->customer_id,
            ]))
            ->assertOk();

        $content = $response->streamedContent();
        $this->assertStringContainsString($serialA, $content);
        $this->assertStringContainsString($customer->name, $content);
        $this->assertStringContainsString('Pendiente documento', $content);
        $this->assertStringNotContainsString($serialB, $content);
    }

    private function inventoryContext(): array
    {
        $suffix = Str::upper(Str::random(6));

        $product = PrecintoProduct::query()->create([
            'code' => 'P_EXPORT_' . $suffix,
            'description' => 'PRECINTO EXPORT TEST',
            'packaging_type' => PrecintoProduct::PACKAGING_BAG,
            'is_active' => true,
        ]);

        $city = City::query()->firstOrCreate(
            ['city_name' => config('precintos.main_city', 'BOGOTA')],
            ['city_store' => 'BODEGA PRINCIPAL']
        );

        $serialA = $this->freshSerial();
        $serialB = $this->freshSerial();
        $codeA = 'EXP-A-' . $suffix;
        $codeB = 'EXP-B-' . $suffix;

        $purchase = app(PrecintoMovementService::class)->registerPurchase([
            'product_id' => $product->id,
            'packaging_type' => PrecintoProduct::PACKAGING_BAG,
            'city_id' => $city->city_name,
            'date' => now()->toDateString(),
            'type' => 'COMPRA',
            'groups' => [
                ['type' => 'BOLSA', 'code' => $codeA, 'serials' => $serialA],
                ['type' => 'BOLSA', 'code' => $codeB, 'serials' => $serialB],
            ],
        ]);

        return [
            $product,
            $city,
            $purchase->groups()->where('code', $codeA)->firstOrFail(),
            $purchase->groups()->where('code', $codeB)->firstOrFail(),
            $serialA,
            $serialB,
        ];
    }

    private function customer(): Customer
    {
        return Customer::create([
            'name' => 'CLIENTE EXPORT ' . Str::upper(Str::random(6)),
            'email' => '',
            'phone' => '',
            'address' => '',
            'city_id' => null,
            'is_warehouse_client' => false,
        ]);
    }

    private function freshSerial(): string
    {
        do {
            $serial = (string) random_int(800000000, 899999999);
        } while (\App\Models\Precinto::query()->where('serial_normalized', $serial)->exists());

        return $serial;
    }

    private function authorizedUser(): self
    {
        $user = User::factory()->create(['two_factor_enabled' => false]);
        $role = Role::findOrCreate('PRECINTOS_EXPORT_TEST', 'web');
        $role->syncPermissions([
            Permission::findOrCreate('precintos.ver', 'web'),
            Permission::findOrCreate('precintos.administrar', 'web'),
        ]);
        $user->syncRoles([$role]);

        $this->actingAs($user->fresh())->withSession(['two_factor_verified' => true]);

        return $this;
    }
}
