<?php

namespace Tests\Feature;

use App\Mail\SupplyPurchaseRequestCreated;
use App\Models\SupplyClient;
use App\Models\SupplyIssueRequest;
use App\Models\SupplyIssueRequestItem;
use App\Models\SupplyProduct;
use App\Models\SupplyPurchaseRecipient;
use App\Models\SupplyRequest;
use App\Models\SupplyRequestItem;
use App\Models\SupplyStockMovement;
use App\Models\User;
use App\Services\Supply\SupplyPurchaseNotificationService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Schema;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

class SupplyModuleTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();

        Config::set('auth.two_factor_enabled', false);
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        if (!Schema::hasTable('supply_purchase_recipients')) {
            Schema::create('supply_purchase_recipients', function (Blueprint $table) {
                $table->id();
                $table->string('name')->nullable();
                $table->string('email')->unique();
                $table->boolean('is_active')->default(true)->index();
                $table->timestamps();
            });
        }
    }

    public function test_internal_user_can_access_supplies_without_customer_context(): void
    {
        Permission::findOrCreate('supplies.admin', 'web');
        Permission::findOrCreate('supplies.request', 'web');
        Role::findOrCreate('PROVEEDURIA_ADMIN', 'web')->syncPermissions(['supplies.admin', 'supplies.request']);

        $user = User::factory()->create([
            'email' => 'supplies-access@example.com',
        ]);
        $user->syncRoles(['PROVEEDURIA_ADMIN']);

        $this->actingAs($user)
            ->get(route('supplies.index'))
            ->assertOk()
            ->assertSee('Módulo de proveeduría');
    }

    public function test_warehouse_only_user_cannot_access_supplies_module(): void
    {
        $warehouseRole = Role::findOrCreate('BODEGA', 'web');
        Permission::findOrCreate('warehouse.view', 'web');

        $user = User::factory()->create([
            'email' => 'warehouse-supplies-blocked@example.com',
        ]);
        $user->syncRoles([$warehouseRole]);

        $this->actingAs($user)
            ->withSession(['selected_customer' => 'BODEGA TEST'])
            ->get(route('supplies.index'))
            ->assertRedirect(route('warehouse.index'));
    }

    public function test_user_can_create_and_audit_supply_request(): void
    {
        Permission::findOrCreate('supplies.admin', 'web');
        Permission::findOrCreate('supplies.request', 'web');
        Role::findOrCreate('PROVEEDURIA_ADMIN', 'web')->syncPermissions(['supplies.admin', 'supplies.request']);

        $user = User::factory()->create([
            'email' => 'supplies-flow@example.com',
        ]);
        $user->syncRoles(['PROVEEDURIA_ADMIN']);

        $product = SupplyProduct::query()->firstOrFail();
        $this->actingAs($user)
            ->post(route('supplies.requests.store'), [
                'product_id' => [$product->id],
                'requested_quantity' => [5],
                'request_notes' => 'Solicitud de prueba',
            ])
            ->assertRedirect(route('supplies.index', ['tab' => 'requests']));

        $requestRecord = SupplyRequest::query()->with('items')->latest('id')->firstOrFail();

        $this->assertSame(SupplyRequest::STATUS_REQUESTED, $requestRecord->status);
        $this->assertNull($requestRecord->supply_client_id);
        $this->assertCount(1, $requestRecord->items);

        $item = $requestRecord->items->first();

        $this->actingAs($user)
            ->put(route('supplies.requests.audit', $requestRecord), [
                'received_by_name' => 'Usuario Receptor',
                'delivered_by_name' => 'Usuario Entrega',
                'audit_notes' => 'Recibido completo',
                'received_quantity' => [
                    $item->id => 5,
                ],
                'observation' => [
                    $item->id => 'Sin novedad',
                ],
            ])
            ->assertRedirect(route('supplies.show', $requestRecord));

        $requestRecord->refresh();
        $item->refresh();

        $this->assertSame(SupplyRequest::STATUS_COMPLETE, $requestRecord->status);
        $this->assertSame(5, $item->received_quantity);
        $this->assertSame(0, $item->missing_quantity);
    }

    public function test_purchase_request_creation_sends_email_to_active_purchase_recipients(): void
    {
        Permission::findOrCreate('supplies.admin', 'web');
        Permission::findOrCreate('supplies.request', 'web');
        Role::findOrCreate('PROVEEDURIA_ADMIN', 'web')->syncPermissions(['supplies.admin', 'supplies.request']);

        Mail::fake();
        $emailOne = 'compras1+' . Str::lower(Str::random(8)) . '@example.com';
        $emailTwo = 'compras2+' . Str::lower(Str::random(8)) . '@example.com';
        $emailInactive = 'inactivo+' . Str::lower(Str::random(8)) . '@example.com';
        SupplyPurchaseRecipient::query()->delete();

        $user = User::factory()->create([
            'email' => 'supplies-mail@example.com',
        ]);
        $user->syncRoles(['PROVEEDURIA_ADMIN']);

        SupplyPurchaseRecipient::query()->create([
            'name' => 'Compras principal',
            'email' => $emailOne,
            'is_active' => true,
        ]);

        SupplyPurchaseRecipient::query()->create([
            'name' => 'Compras respaldo',
            'email' => $emailTwo,
            'is_active' => true,
        ]);

        SupplyPurchaseRecipient::query()->create([
            'name' => 'Compras inactivo',
            'email' => $emailInactive,
            'is_active' => false,
        ]);

        $client = SupplyClient::query()->first();
        $product = SupplyProduct::query()->firstOrFail();
        $supplyRequest = SupplyRequest::query()->create([
            'request_number' => 'SOL-TEST-' . Str::upper(Str::random(6)),
            'requested_by_user_id' => $user->id,
            'supply_client_id' => $client?->id,
            'status' => SupplyRequest::STATUS_REQUESTED,
            'request_notes' => 'Pedido para compras',
            'requested_at' => now(),
        ]);

        SupplyRequestItem::query()->create([
            'supply_request_id' => $supplyRequest->id,
            'supply_product_id' => $product->id,
            'requested_quantity' => 3,
            'received_quantity' => 0,
            'missing_quantity' => 0,
        ]);

        $sent = app(SupplyPurchaseNotificationService::class)->sendRequestCreatedNotification($supplyRequest);

        $this->assertSame(2, $sent);
        Mail::assertSent(SupplyPurchaseRequestCreated::class);
    }

    public function test_supply_analytics_tab_shows_client_consumption_metrics(): void
    {
        Permission::findOrCreate('supplies.admin', 'web');
        Permission::findOrCreate('supplies.request', 'web');
        Role::findOrCreate('PROVEEDURIA_ADMIN', 'web')->syncPermissions(['supplies.admin', 'supplies.request']);

        $user = User::factory()->create([
            'email' => 'supplies-analytics@example.com',
        ]);
        $user->syncRoles(['PROVEEDURIA_ADMIN']);

        $client = SupplyClient::query()->firstOrFail();
        $product = SupplyProduct::query()->firstOrFail();

        $issueRequest = SupplyIssueRequest::query()->create([
            'request_number' => 'SAL-TEST-001',
            'requested_by_user_id' => $user->id,
            'prepared_by_user_id' => $user->id,
            'closed_by_user_id' => $user->id,
            'supply_client_id' => $client->id,
            'status' => SupplyIssueRequest::STATUS_CLOSED,
            'requested_at' => now()->subDays(2),
            'ready_at' => now()->subDay(),
            'closed_at' => now()->subDay(),
        ]);

        SupplyIssueRequestItem::query()->create([
            'supply_issue_request_id' => $issueRequest->id,
            'supply_product_id' => $product->id,
            'requested_quantity' => 6,
            'reserved_quantity' => 6,
            'delivered_quantity' => 6,
            'available_quantity_at_request' => 20,
        ]);

        $this->actingAs($user)
            ->get(route('supplies.index', [
                'tab' => 'analytics',
                'analytics_client_id' => $client->id,
                'analytics_from' => now()->subWeek()->format('Y-m-d'),
                'analytics_to' => now()->format('Y-m-d'),
            ]))
            ->assertOk()
            ->assertSee('Analitica de consumo por cliente')
            ->assertSee($client->name)
            ->assertSee('Pendientes de soporte');
    }

    public function test_admin_can_parameterize_stock_thresholds_for_selected_supply_products(): void
    {
        Permission::findOrCreate('supplies.admin', 'web');
        Role::findOrCreate('PROVEEDURIA_ADMIN', 'web')->syncPermissions(['supplies.admin']);

        $user = User::factory()->create();
        $user->syncRoles(['PROVEEDURIA_ADMIN']);

        $product = SupplyProduct::query()->firstOrFail();

        $this->actingAs($user)
            ->put(route('supplies.products.stock-thresholds.update'), [
                'apply_to' => 'selected',
                'product_ids' => [$product->id],
                'minimum_stock' => 8,
                'medium_stock' => 20,
            ])
            ->assertRedirect(route('supplies.index', ['tab' => 'products']));

        $product->refresh();
        $this->assertSame(8, (int) $product->minimum_stock);
        $this->assertSame(20, (int) $product->medium_stock);
    }

    public function test_admin_can_download_the_supply_catalog_import_template(): void
    {
        Permission::findOrCreate('supplies.admin', 'web');
        Role::findOrCreate('PROVEEDURIA_ADMIN', 'web')->syncPermissions(['supplies.admin']);

        $user = User::factory()->create();
        $user->syncRoles(['PROVEEDURIA_ADMIN']);

        $this->actingAs($user)
            ->get(route('supplies.products.template'))
            ->assertOk()
            ->assertHeader('content-disposition');
    }

    public function test_admin_can_import_supply_catalog_and_add_initial_stock(): void
    {
        Permission::findOrCreate('supplies.admin', 'web');
        Role::findOrCreate('PROVEEDURIA_ADMIN', 'web')->syncPermissions(['supplies.admin']);

        $user = User::factory()->create();
        $user->syncRoles(['PROVEEDURIA_ADMIN']);

        $existingProduct = SupplyProduct::query()->firstOrFail();
        $existingProduct->update([
            'minimum_stock' => 3,
            'medium_stock' => 8,
            'is_active' => false,
        ]);
        $initialStock = (int) $existingProduct->stock_on_hand;
        $newCatalogNumber = ((int) SupplyProduct::query()->max('catalog_number')) + 1000;
        $csv = implode("\n", [
            'ID_CATALOGO,NOMBRE,DESCRIPCION,STOCK_INICIAL,STOCK_MINIMO,STOCK_MEDIO,ACTIVO',
            $existingProduct->catalog_number . ',PRODUCTO ACTUALIZADO,Actualizado desde archivo,4,100,200,SI',
            $newCatalogNumber . ',PRODUCTO CARGADO,Producto creado desde archivo,7',
        ]);

        $this->actingAs($user)
            ->post(route('supplies.products.import'), [
                'file' => UploadedFile::fake()->createWithContent('catalogo.csv', $csv),
            ])
            ->assertRedirect(route('supplies.index', ['tab' => 'products']));

        $existingProduct->refresh();
        $this->assertSame($initialStock + 4, (int) $existingProduct->stock_on_hand);
        $this->assertSame(3, (int) $existingProduct->minimum_stock);
        $this->assertSame(8, (int) $existingProduct->medium_stock);
        $this->assertFalse($existingProduct->is_active);
        $this->assertDatabaseHas('supply_products', [
            'catalog_number' => $newCatalogNumber,
            'name' => 'PRODUCTO CARGADO',
            'stock_on_hand' => 7,
        ]);
        $this->assertTrue(SupplyStockMovement::query()
            ->where('supply_product_id', $existingProduct->id)
            ->where('movement_type', 'initial_catalog_import')
            ->where('quantity', 4)
            ->exists());
    }

    public function test_supply_analytics_export_downloads_excel_file(): void
    {
        Permission::findOrCreate('supplies.admin', 'web');
        Permission::findOrCreate('supplies.request', 'web');
        Role::findOrCreate('PROVEEDURIA_ADMIN', 'web')->syncPermissions(['supplies.admin', 'supplies.request']);

        $user = User::factory()->create([
            'email' => 'supplies-export@example.com',
        ]);
        $user->syncRoles(['PROVEEDURIA_ADMIN']);

        $client = SupplyClient::query()->firstOrFail();

        $this->actingAs($user)
            ->get(route('supplies.analytics.export', [
                'analytics_client_id' => $client->id,
                'analytics_from' => now()->subMonth()->format('Y-m-d'),
                'analytics_to' => now()->format('Y-m-d'),
            ]))
            ->assertOk()
            ->assertHeader('content-disposition');
    }

    public function test_only_superadmin_can_delete_a_purchase_request_and_related_records(): void
    {
        Permission::findOrCreate('supplies.admin', 'web');
        Role::findOrCreate('PROVEEDURIA_ADMIN', 'web')->syncPermissions(['supplies.admin']);
        Role::findOrCreate('SUPERADMIN', 'web')->syncPermissions(['supplies.admin']);

        $admin = User::factory()->create();
        $admin->syncRoles(['PROVEEDURIA_ADMIN']);
        $superAdmin = User::factory()->create();
        $superAdmin->syncRoles(['SUPERADMIN']);
        $product = SupplyProduct::query()->firstOrFail();
        $product->update(['stock_on_hand' => 2, 'reserved_stock' => 0]);
        $purchaseRequest = SupplyRequest::query()->create([
            'request_number' => 'SOL-DELETE-TEST',
            'requested_by_user_id' => $admin->id,
            'status' => SupplyRequest::STATUS_REQUESTED,
            'requested_at' => now(),
        ]);
        $item = $purchaseRequest->items()->create([
            'supply_product_id' => $product->id,
            'requested_quantity' => 2,
            'received_quantity' => 2,
            'missing_quantity' => 0,
        ]);
        $movement = SupplyStockMovement::query()->create([
            'supply_product_id' => $product->id,
            'user_id' => $admin->id,
            'movement_type' => 'receipt_audit',
            'quantity' => 2,
            'stock_on_hand_after' => 2,
            'reserved_stock_after' => 0,
            'reference_type' => SupplyRequest::class,
            'reference_id' => $purchaseRequest->id,
        ]);

        $this->actingAs($admin)
            ->delete(route('supplies.requests.destroy', $purchaseRequest))
            ->assertForbidden();

        $this->actingAs($superAdmin)
            ->delete(route('supplies.requests.destroy', $purchaseRequest))
            ->assertRedirect(route('supplies.index', ['tab' => 'requests']));

        $this->assertDatabaseMissing('supply_requests', ['id' => $purchaseRequest->id]);
        $this->assertDatabaseMissing('supply_request_items', ['id' => $item->id]);
        $this->assertDatabaseMissing('supply_stock_movements', ['id' => $movement->id]);
        $this->assertSame(0, (int) $product->fresh()->stock_on_hand);
    }

    public function test_inventory_control_view_and_export_use_stock_movements(): void
    {
        Permission::findOrCreate('supplies.admin', 'web');
        Role::findOrCreate('PROVEEDURIA_ADMIN', 'web')->syncPermissions(['supplies.admin']);

        $admin = User::factory()->create();
        $admin->syncRoles(['PROVEEDURIA_ADMIN']);
        $product = SupplyProduct::query()->firstOrFail();
        $product->update(['stock_on_hand' => 4, 'reserved_stock' => 0]);
        SupplyStockMovement::query()->create([
            'supply_product_id' => $product->id,
            'user_id' => $admin->id,
            'movement_type' => 'initial_catalog_import',
            'quantity' => 4,
            'stock_on_hand_after' => 4,
            'reserved_stock_after' => 0,
            'notes' => 'Movimiento de prueba',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->actingAs($admin)
            ->get(route('supplies.index', ['tab' => 'control']))
            ->assertOk()
            ->assertSee('Control de inventario')
            ->assertSee($product->name);

        $this->actingAs($admin)
            ->get(route('supplies.inventory-control.export', [
                'control_product_id' => $product->id,
                'control_from' => now()->subDay()->format('Y-m-d'),
                'control_to' => now()->format('Y-m-d'),
            ]))
            ->assertOk()
            ->assertHeader('content-disposition');
    }
}
