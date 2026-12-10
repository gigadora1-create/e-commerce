<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\User;
use App\Services\CustomerAccessService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class CustomerContextTypeFilterTest extends TestCase
{
    use DatabaseTransactions;

    public function test_context_excludes_unclassified_customers_and_scopes_by_user_type(): void
    {
        $normal = $this->customer('Cliente normal', Customer::TYPE_NORMAL, false);
        $warehouse = $this->customer('Cliente bodegaje', Customer::TYPE_WAREHOUSE, true);
        $notApplicable = $this->customer('Cliente no aplica', Customer::TYPE_NOT_APPLICABLE, false);

        $normalUser = User::factory()->create();
        $normalUser->syncRoles([Role::findOrCreate('CUSTOMER_CONTEXT_NORMAL_TEST', 'web')]);

        $normalCustomers = app(CustomerAccessService::class)->availableCustomers($normalUser);

        $this->assertTrue($normalCustomers->contains('customer_id', $normal->customer_id));
        $this->assertFalse($normalCustomers->contains('customer_id', $warehouse->customer_id));
        $this->assertFalse($normalCustomers->contains('customer_id', $notApplicable->customer_id));

        $warehouseUser = User::factory()->create();
        $warehouseUser->syncRoles([Role::findOrCreate('BODEGA', 'web')]);
        $warehouseUser->customerAccesses()->attach($warehouse->customer_id);

        $warehouseCustomers = app(CustomerAccessService::class)->availableCustomers($warehouseUser);

        $this->assertTrue($warehouseCustomers->contains('customer_id', $warehouse->customer_id));
        $this->assertFalse($warehouseCustomers->contains('customer_id', $notApplicable->customer_id));
    }

    private function customer(string $name, string $type, bool $warehouse): Customer
    {
        return Customer::create([
            'name' => $name,
            'email' => strtolower(str_replace(' ', '-', $name)) . '-' . uniqid() . '@example.com',
            'phone' => '3000000000',
            'address' => 'Direccion de prueba',
            'customer_type' => $type,
            'is_warehouse_client' => $warehouse,
        ]);
    }
}
