<?php

namespace Tests\Feature;

use App\Models\PrecintoPackage;
use App\Models\Precinto;
use App\Models\PrecintoMovement;
use App\Models\PrecintoProduct;
use App\Services\Precintos\PrecintoDamageService;
use App\Services\Precintos\PrecintoMovementService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Str;
use InvalidArgumentException;
use Tests\TestCase;

class PrecintoDamageTest extends TestCase
{
    use DatabaseTransactions;

    public function test_damage_is_allowed_when_client_exit_is_not_complete(): void
    {
        [$serial, $service] = $this->createExit(false);

        $this->assertSame(1, app(PrecintoDamageService::class)->report($serial, 'Dañado en traslado', null, null));
    }

    public function test_damage_is_blocked_only_when_exit_is_complete(): void
    {
        [$serial, $service] = $this->createExit(true);

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Salida completa');
        app(PrecintoDamageService::class)->report($serial, 'Prueba', null, null);
    }

    public function test_loss_sets_lost_status_and_stores_the_document(): void
    {
        [$serial] = $this->createExit(false);

        $count = app(PrecintoDamageService::class)->report(
            $serial,
            'Hurto en bodega',
            'Denuncia 123',
            null,
            \App\Models\PrecintoDamageReport::TYPE_LOST,
            'precintos_bajas/denuncia.pdf',
            'denuncia.pdf'
        );

        $this->assertSame(1, $count);
        $this->assertSame(Precinto::STATUS_LOST, Precinto::query()->where('serial', $serial)->value('status'));

        $report = \App\Models\PrecintoDamageReport::query()->where('serial', $serial)->latest('id')->firstOrFail();
        $this->assertSame(\App\Models\PrecintoDamageReport::TYPE_LOST, $report->type);
        $this->assertTrue($report->is_lost);
        $this->assertSame('Pérdida o hurto', $report->type_label);
        $this->assertSame('precintos_bajas/denuncia.pdf', $report->document_path);
        $this->assertSame('denuncia.pdf', $report->document_name);
        $this->assertTrue($report->has_document);
    }

    public function test_exact_serial_is_checked_when_normalized_values_collide(): void    {
        $product = PrecintoProduct::create([
            'code' => 'P_COLISION_' . Str::upper(Str::random(6)),
            'description' => 'Precinto botella',
            'packaging_type' => PrecintoProduct::PACKAGING_BOX,
            'is_active' => true,
        ]);
        $serial = (string) random_int(7000000, 7999998);
        $legacy = Precinto::create([
            'product_id' => $product->id,
            'serial' => $serial,
            'serial_normalized' => $serial,
            'status' => Precinto::STATUS_AVAILABLE,
        ]);
        $otherProduct = PrecintoProduct::create([
            'code' => 'P_COLISION_B_' . Str::upper(Str::random(6)),
            'description' => 'Precinto correa',
            'packaging_type' => PrecintoProduct::PACKAGING_BAG,
            'is_active' => true,
        ]);
        $similar = Precinto::create([
            'product_id' => $otherProduct->id,
            'serial' => 'J' . $serial,
            'serial_normalized' => $serial,
            'status' => Precinto::STATUS_AVAILABLE,
        ]);
        $city = app(PrecintoMovementService::class)->mainCity();

        PrecintoMovement::create([
            'precinto_id' => $similar->id,
            'date' => now()->toDateString(),
            'origin_city_id' => $city->city_id,
            'destination_city_id' => $city->city_id,
            'role' => PrecintoMovement::ROLE_CLIENT,
            'support_returned' => true,
        ]);

        $this->assertSame(1, app(PrecintoDamageService::class)->report($serial, 'Prueba de coincidencia', null, null));
    }

    private function createExit(bool $complete): array
    {
        $product = PrecintoProduct::create([
            'code' => 'P_DANO_' . Str::upper(Str::random(6)),
            'description' => 'Precinto correa',
            'packaging_type' => PrecintoProduct::PACKAGING_BAG,
            'is_active' => true,
        ]);
        $package = PrecintoPackage::create([
            'product_id' => $product->id,
            'name' => 'BOLSA_DANO_' . Str::upper(Str::random(5)),
            'is_active' => true,
        ]);
        $movementService = app(PrecintoMovementService::class);
        $city = $movementService->mainCity();
        $serial = (string) random_int(8000000, 8999998);

        $movementService->registerPurchase([
            'product_id' => $product->id,
            'package_id' => $package->id,
            'city_id' => $city->city_name,
            'date' => now()->toDateString(),
            'quantity' => 1,
            'serials' => $serial,
            'type' => 'COMPRA',
        ]);
        $customer = \App\Models\Customer::create([
            'name' => 'Cliente daño ' . Str::upper(Str::random(5)),
            'email' => 'dano-' . uniqid() . '@example.com',
            'phone' => '3000000000',
            'address' => 'Direccion',
            'customer_type' => \App\Models\Customer::TYPE_NORMAL,
            'is_warehouse_client' => false,
        ]);
        $movementService->registerExit([
            'product_id' => $product->id,
            'origin_city_id' => $city->city_name,
            'role' => PrecintoMovement::ROLE_CLIENT,
            'customer_id' => $customer->customer_id,
            'date' => now()->toDateString(),
            'serials' => $serial,
            'support_returned' => $complete,
        ]);

        return [$serial, $movementService];
    }
}
