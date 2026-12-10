<?php

namespace Tests\Feature;

use App\Models\Precinto;
use App\Models\PrecintoMovement;
use App\Models\PrecintoPackage;
use App\Models\PrecintoProduct;
use App\Services\Precintos\PrecintoActaService;
use App\Services\Precintos\PrecintoMovementService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Str;
use Tests\TestCase;

class PrecintoActaTest extends TestCase
{
    use DatabaseTransactions;

    public function test_exit_generates_a_prefilled_acta_with_all_serials(): void
    {
        $product = PrecintoProduct::create([
            'code' => 'P_ACTA_' . Str::upper(Str::random(6)),
            'description' => 'Precinto botella',
            'packaging_type' => PrecintoProduct::PACKAGING_BOX,
            'is_active' => true,
        ]);
        $package = PrecintoPackage::create([
            'product_id' => $product->id,
            'name' => 'CAJA_ACTA_' . Str::upper(Str::random(5)),
            'is_active' => true,
        ]);
        $city = app(PrecintoMovementService::class)->mainCity();
        $serials = [(string) random_int(8000000, 8999998), (string) random_int(9000000, 9999998)];
        $movementService = app(PrecintoMovementService::class);

        $movementService->registerPurchase([
            'product_id' => $product->id,
            'package_id' => $package->id,
            'city_id' => $city->city_name,
            'date' => now()->toDateString(),
            'quantity' => 2,
            'serials' => implode(',', $serials),
            'type' => 'COMPRA',
        ]);
        $created = $movementService->registerExit([
            'product_id' => $product->id,
            'origin_city_id' => $city->city_name,
            'role' => PrecintoMovement::ROLE_REGIONAL,
            'destination_city_id' => $city->city_name,
            'date' => now()->toDateString(),
            'serials' => implode(',', $serials),
            'requester_name' => 'Solicitante de prueba',
        ]);

        $acta = app(PrecintoActaService::class)->generate($created);
        $absolutePath = storage_path('app/public/' . $acta['path']);
        $pdfPath = storage_path('app/public/' . $acta['pdf_path']);

        try {
            $this->assertFileExists($absolutePath);
            $this->assertFileExists($pdfPath);
            $this->assertStringStartsWith('%PDF', file_get_contents($pdfPath));
            $zip = new \ZipArchive();
            $this->assertTrue($zip->open($absolutePath) === true);
            $xml = $zip->getFromName('word/document.xml');
            $zip->close();
            $this->assertStringContainsString('Solicitante de prueba', $xml);
            $this->assertStringContainsString('Total Precintos: 2', $xml);
            $this->assertStringNotContainsString('DD/MM/AA', $xml);
            $this->assertStringContainsString($serials[0], $xml);
            $this->assertStringContainsString($serials[1], $xml);
            $this->assertDatabaseHas('precinto_movements', [
                'id' => $created->first()->id,
                'acta_file_name' => $acta['name'],
            ]);
            $this->assertSame($acta['path'], $created->first()->fresh()->acta_file_path);
        } finally {
            @unlink($absolutePath);
            @unlink($pdfPath);
        }
    }
}
