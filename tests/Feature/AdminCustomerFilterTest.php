<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class AdminCustomerFilterTest extends TestCase
{
    use DatabaseTransactions;

    public function test_admin_customer_assignment_lists_normal_and_warehouse_customers(): void
    {
        $normal = $this->customer('Cliente normal admin', Customer::TYPE_NORMAL, false);
        $warehouse = $this->customer('Cliente bodegaje admin', Customer::TYPE_WAREHOUSE, true);
        $notApplicable = $this->customer('Cliente no aplica admin', Customer::TYPE_NOT_APPLICABLE, false);

        $target = User::factory()->create(['two_factor_enabled' => false]);
        $superAdmin = User::factory()->create(['two_factor_enabled' => false]);
        $superAdmin->syncRoles([Role::findOrCreate('SUPERADMIN', 'web')]);

        $this->actingAs($superAdmin)->withSession(['two_factor_verified' => true])
            ->get(route('admin.edit', $target->id))
            ->assertOk()
            ->assertSee($normal->name)
            ->assertSee($warehouse->name)
            ->assertDontSee($notApplicable->name);
    }

    public function test_admin_cannot_assign_a_non_operational_customer(): void
    {
        $notApplicable = $this->customer('Cliente no aplica no asignable', Customer::TYPE_NOT_APPLICABLE, false);
        $target = User::factory()->create(['two_factor_enabled' => false]);
        $superAdmin = User::factory()->create(['two_factor_enabled' => false]);
        $superAdmin->syncRoles([Role::findOrCreate('SUPERADMIN', 'web')]);

        $this->actingAs($superAdmin)->withSession(['two_factor_verified' => true])
            ->put(route('admin.update', $target->id), [
                'customer_ids' => [$notApplicable->customer_id],
            ])
            ->assertSessionHasErrors('customer_ids.0');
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
