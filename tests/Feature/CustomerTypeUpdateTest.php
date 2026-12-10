<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class CustomerTypeUpdateTest extends TestCase
{
    use DatabaseTransactions;

    public function test_customer_type_can_be_updated_with_put(): void
    {
        $customer = Customer::create([
            'name' => 'Cliente tipo de prueba',
            'email' => 'cliente-tipo-' . uniqid() . '@example.com',
            'phone' => '3000000000',
            'address' => 'Direccion de prueba',
            'customer_type' => Customer::TYPE_NOT_APPLICABLE,
            'is_warehouse_client' => false,
        ]);

        $user = User::factory()->create();
        $user->syncRoles([Role::findOrCreate('SUPERADMIN', 'web')]);

        $response = $this->actingAs($user)
            ->withSession(['two_factor_verified' => true])
            ->withSession(['selected_customers' => [$customer->name]])
            ->putJson(route('customers.update', $customer->customer_id), [
            'name' => $customer->name,
            'email' => $customer->email,
            'phone' => $customer->phone,
            'address' => $customer->address,
            'customer_type' => Customer::TYPE_WAREHOUSE,
        ]);

        $response->assertOk()->assertJson(['success' => 'Cliente actualizado correctamente']);
        $this->assertDatabaseHas('customers', [
            'customer_id' => $customer->customer_id,
            'customer_type' => Customer::TYPE_WAREHOUSE,
            'is_warehouse_client' => true,
        ]);
    }
}
