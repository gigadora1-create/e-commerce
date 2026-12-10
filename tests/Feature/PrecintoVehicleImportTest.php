<?php

namespace Tests\Feature;

use App\Models\City;
use App\Models\Customer;
use App\Models\PrecintoVehicle;
use App\Services\Precintos\PrecintoVehicleImportService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Tests\TestCase;

class PrecintoVehicleImportTest extends TestCase
{
    use DatabaseTransactions;

    public function test_vehicle_file_import_creates_and_updates_by_plate(): void
    {
        $customer = Customer::create([
            'name' => 'Cliente Vehiculos Import Test',
            'email' => 'vehiculos-import-' . uniqid() . '@example.com',
            'phone' => '3000000000',
            'address' => 'Direccion de prueba',
            'customer_type' => Customer::TYPE_NORMAL,
            'is_warehouse_client' => false,
        ]);
        $city = City::query()->firstOrCreate(['city_name' => 'BOGOTA'], ['city_store' => 'PRINCIPAL']);
        $existingPlate = $this->freshPlate();
        $newPlate = $this->freshPlate();
        PrecintoVehicle::create(['plate' => $existingPlate, 'status' => 'ACTIVO']);

        $path = tempnam(sys_get_temp_dir(), 'vehicle-import-') . '.xlsx';
        $spreadsheet = new Spreadsheet();
        $spreadsheet->getActiveSheet()->fromArray([
            ['PLACA', 'CONDUCTOR', 'CLIENTE', 'REGIONAL', 'ESTADO'],
            [$existingPlate, 'Conductor actualizado', (string) $customer->customer_id, (string) $city->city_id, 'INACTIVO'],
            [$newPlate, 'Nuevo conductor', $customer->name, $city->city_name, 'ACTIVO'],
        ]);
        (new Xlsx($spreadsheet))->save($path);
        $spreadsheet->disconnectWorksheets();

        try {
            $report = app(PrecintoVehicleImportService::class)->import($path);
        } finally {
            @unlink($path);
        }

        $this->assertSame(2, $report['total']);
        $this->assertSame(1, $report['created']);
        $this->assertSame(1, $report['updated']);
        $this->assertDatabaseHas('precinto_vehicles', [
            'plate' => $existingPlate,
            'driver' => 'Conductor actualizado',
            'status' => 'INACTIVO',
            'customer_id' => $customer->customer_id,
            'city_id' => $city->city_id,
        ]);
        $this->assertDatabaseHas('precinto_vehicles', ['plate' => $newPlate]);
    }

    public function test_flat_file_allows_missing_or_unknown_customer_and_regional_and_activates_new_vehicles(): void
    {
        $plateA = $this->freshPlate();
        $plateB = $this->freshPlate();

        $path = tempnam(sys_get_temp_dir(), 'vehicle-flat-') . '.txt';
        // Archivo plano con punto y coma, acentos y datos opcionales vacios o inexistentes.
        file_put_contents($path, "PLACA;CONDUCTOR;CLIENTE;REGIONAL;ESTADO\n{$plateA};Luis Perez;;;NUEVO\n{$plateB};Ana Ruiz;Cliente inexistente;Regional inexistente;\n");

        try {
            $report = app(PrecintoVehicleImportService::class)->import($path);
        } finally {
            @unlink($path);
        }

        $this->assertSame(2, $report['total']);
        $this->assertSame(2, $report['created']);

        foreach ([$plateA, $plateB] as $plate) {
            $vehicle = PrecintoVehicle::where('plate', $plate)->firstOrFail();
            $this->assertSame('ACTIVO', $vehicle->status);
            $this->assertNull($vehicle->customer_id);
            $this->assertNull($vehicle->city_id);
        }
    }

    public function test_duplicate_plates_in_file_are_skipped_instead_of_failing(): void
    {
        $plate = $this->freshPlate();

        $path = tempnam(sys_get_temp_dir(), 'vehicle-dupe-') . '.csv';
        file_put_contents($path, "PLACA,CONDUCTOR\n{$plate},Primero\n{$plate},Segundo\n");

        try {
            $report = app(PrecintoVehicleImportService::class)->import($path);
        } finally {
            @unlink($path);
        }

        $this->assertSame(1, $report['total']);
        $this->assertSame(1, $report['created']);
        $this->assertSame(1, $report['skipped']);
        $this->assertSame('Primero', PrecintoVehicle::where('plate', $plate)->value('driver'));
    }

    private function freshPlate(): string
    {
        do {
            $plate = chr(random_int(65, 90)) . chr(random_int(65, 90)) . chr(random_int(65, 90))
                . str_pad((string) random_int(0, 999), 3, '0', STR_PAD_LEFT);
        } while (PrecintoVehicle::query()->where('plate', $plate)->exists());

        return $plate;
    }
}
