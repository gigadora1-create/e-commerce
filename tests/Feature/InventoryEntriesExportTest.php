<?php

namespace Tests\Feature;

use App\Exports\InventoryEntriesExport;
use App\Models\Inventory;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Maatwebsite\Excel\Facades\Excel;
use Tests\TestCase;

class InventoryEntriesExportTest extends TestCase
{
    use DatabaseTransactions;

    public function test_entries_export_returns_one_row_per_income_like_the_detail_view(): void
    {
        $customer = $this->unique('CLIENTE');
        $sku = $this->unique('SKU');

        $older = $this->createInventory([
            'customer' => $customer,
            'sku' => $sku,
            'status' => 'INGRESO',
            'entry_date' => '2026-01-10',
            'warehouse' => 'BODEGA_TEST',
            'item_description' => 'PRODUCTO TEST',
            'quantity' => 25,
            'value' => 1500.50,
            'document_path' => 'documents/ingresos/soporte.pdf',
        ]);

        $newer = $this->createInventory([
            'customer' => $customer,
            'sku' => $sku . '-2',
            'status' => 'INGRESO',
            'entry_date' => '2026-01-20',
            'warehouse' => 'BODEGA_TEST',
            'item_description' => 'PRODUCTO TEST 2',
            'quantity' => 10,
            'value' => 200,
        ]);

        // Los registros que no son ingresos no deben formar parte del historial.
        $this->createInventory([
            'customer' => $customer,
            'sku' => $sku . '-3',
            'status' => 'RETENCION',
            'entry_date' => '2026-01-15',
            'warehouse' => 'BODEGA_TEST',
            'item_description' => 'PRODUCTO RETENIDO',
        ]);

        $export = new InventoryEntriesExport('2026-01-01', '2026-01-31', null, null, null, $customer);
        $rows = $export->collection();

        $this->assertCount(2, $rows);
        $this->assertSame($newer->id, $rows->first()->id, 'Los ingresos deben ordenarse del más reciente al más antiguo.');
        $this->assertSame($older->id, $rows->last()->id);
        $this->assertTrue($rows->every(fn ($row) => $row->status === 'INGRESO'));

        $mapped = $export->map($rows->last());

        $this->assertCount(count($export->headings()), $mapped);
        $this->assertSame($customer, $mapped[0]);
        $this->assertSame($sku, $mapped[1]);
        $this->assertSame('INGRESO', $mapped[2]);
        $this->assertSame('10/01/2026', $mapped[6]);
        $this->assertSame('BODEGA_TEST', $mapped[7]);
        $this->assertSame('PRODUCTO TEST', $mapped[10]);
        $this->assertSame(25, $mapped[11]);
        $this->assertEquals(1500.50, $mapped[12]);
        $this->assertStringContainsString('documents/ingresos/soporte.pdf', $mapped[16]);
    }

    public function test_entries_export_applies_date_product_warehouse_and_location_filters(): void
    {
        $customer = $this->unique('CLIENTE');

        $matching = $this->createInventory([
            'customer' => $customer,
            'sku' => $this->unique('SKU'),
            'status' => 'INGRESO',
            'entry_date' => '2026-02-15',
            'warehouse' => 'BODEGA_A',
            'localizacion' => 'A1',
            'item_description' => 'PRODUCTO A',
        ]);

        $this->createInventory([
            'customer' => $customer,
            'sku' => $this->unique('SKU'),
            'status' => 'INGRESO',
            'entry_date' => '2026-02-15',
            'warehouse' => 'BODEGA_B',
            'localizacion' => 'B1',
            'item_description' => 'PRODUCTO B',
        ]);

        $this->createInventory([
            'customer' => $customer,
            'sku' => $this->unique('SKU'),
            'status' => 'INGRESO',
            'entry_date' => '2025-12-31',
            'warehouse' => 'BODEGA_A',
            'localizacion' => 'A1',
            'item_description' => 'PRODUCTO A',
        ]);

        $export = new InventoryEntriesExport('2026-02-01', '2026-02-28', 'PRODUCTO A', 'BODEGA_A', 'A1', $customer);
        $rows = $export->collection();

        $this->assertCount(1, $rows);
        $this->assertSame($matching->id, $rows->first()->id);
    }

    public function test_both_inventory_controllers_download_the_entries_report(): void
    {
        $this->withoutMiddleware();

        Excel::fake();
        Excel::matchByRegex();

        $customer = $this->unique('CLIENTE');
        $this->createInventory([
            'customer' => $customer,
            'sku' => $this->unique('SKU'),
            'status' => 'INGRESO',
            'entry_date' => '2026-03-05',
            'warehouse' => 'BODEGA_ENDPOINT',
            'item_description' => 'PRODUCTO ENDPOINT',
        ]);

        $this->withSession([
            'selected_customer' => $customer,
            'selected_customers' => [$customer],
        ])->post(route('inventories.export'))->assertOk();

        Excel::assertDownloaded('/^ingresos_inventario_e-commerce_/', function ($export) use ($customer) {
            return $export instanceof InventoryEntriesExport
                && $export->collection()->count() === 1
                && $export->collection()->first()->customer === $customer;
        });

        $this->withSession([
            'selected_customer' => $customer,
            'selected_customers' => [$customer],
        ])->post(route('inventory-details.export'))->assertOk();

        Excel::assertDownloaded('/^ingresos_inventario_detalle_/', function ($export) use ($customer) {
            return $export instanceof InventoryEntriesExport
                && $export->collection()->count() === 1
                && $export->collection()->first()->customer === $customer;
        });
    }

    private function createInventory(array $attributes = []): Inventory
    {
        return Inventory::query()->create(array_merge([
            'inventory_id' => 1,
            'sku' => $this->unique('SKU'),
            'status' => 'INGRESO',
            'batch' => 'LOTE-TEST',
            'expiry_date' => '2027-01-01',
            'item_condition' => 'OK',
            'entry_date' => '2026-01-01',
            'warehouse' => 'BODEGA_TEST',
            'localizacion' => 'Z1',
            'commerce' => 'COMERCIO TEST',
            'item_description' => 'PRODUCTO TEST',
            'quantity' => 1,
            'value' => 0,
            'type' => 'NACIONAL',
            'observations' => 'PRUEBA',
            'customer' => $this->unique('CLIENTE'),
        ], $attributes));
    }

    private function unique(string $prefix): string
    {
        return $prefix . '_' . strtoupper(substr(md5(uniqid('', true)), 0, 10));
    }
}
