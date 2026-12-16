<?php

namespace Tests\Feature;

use App\Models\City;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class PrecintoPagesTest extends TestCase
{
    use DatabaseTransactions;

    public function test_all_module_pages_render_for_an_authorized_user(): void
    {
        City::query()->firstOrCreate(
            ['city_name' => config('precintos.main_city', 'BOGOTA')],
            ['city_store' => 'BODEGA PRINCIPAL']
        );

        $user = User::factory()->create(['two_factor_enabled' => false]);
        $role = Role::findOrCreate('PRECINTOS_PAGES_TEST', 'web');

        $permissions = collect([
            'precintos.ver',
            'precintos.registrar',
            'precintos.traslados',
            'precintos.salida_regional',
            'precintos.administrar',
        ])->map(fn (string $name) => Permission::findOrCreate($name, 'web'));

        $role->syncPermissions($permissions);
        $user->syncRoles([$role]);

        $this->actingAs($user->fresh())->withSession(['two_factor_verified' => true]);

        $pages = [
            'precintos.index' => 'precintos.index',
            'precintos.movements' => 'precintos.movements',
            'precintos.custody' => 'precintos.custody',
            'precintos.purchases' => 'precintos.purchases',
            'precintos.vehicles' => 'precintos.vehicles',
            'precintos.purchases.create' => 'precintos.purchase_create',
            'precintos.exits.create' => 'precintos.exit_create',
            'precintos.regional' => 'precintos.regional',
        ];

        foreach ($pages as $route => $view) {
            $this->get(route($route))
                ->assertOk()
                ->assertViewIs($view)
                ->assertSee('precinto-nav', false);
        }

        $this->get(route('precintos.regional'))
            ->assertOk()
            ->assertSee("fetch('/preferences'", false);
    }

    public function test_precinto_admin_can_download_driver_sheet(): void
    {
        $user = User::factory()->create(['two_factor_enabled' => false]);
        $role = Role::findOrCreate('PRECINTOS_ADMIN', 'web');
        $role->givePermissionTo(Permission::findOrCreate('precintos.ver', 'web'));
        $user->syncRoles([$role]);
        $this->actingAs($user->fresh())->withSession(['two_factor_verified' => true]);

        $this->get(route('precintos.custody'))->assertOk()->assertSee('Planilla conductores');
        $response = $this->get(route('precintos.custody.manual'))
            ->assertOk()
            ->assertDownload('planilla-conductores.pdf')
            ->assertHeader('Content-Type', 'application/pdf');
        $this->assertSame('%PDF-', file_get_contents($response->getFile()->getPathname(), false, null, 0, 5));
    }

    public function test_filter_pages_offer_a_clear_button(): void
    {
        $user = User::factory()->create(['two_factor_enabled' => false]);
        $role = Role::findOrCreate('PRECINTOS_CLEAR_FILTERS_TEST', 'web');
        $role->syncPermissions(collect([
            'precintos.ver',
            'precintos.registrar',
            'precintos.administrar',
        ])->map(fn (string $name) => Permission::findOrCreate($name, 'web')));

        $user->syncRoles([$role]);
        $this->actingAs($user->fresh())->withSession(['two_factor_verified' => true]);

        foreach ([
            'precintos.index',
            'precintos.custody',
            'precintos.purchases',
            'precintos.movements',
            'precintos.regional',
            'precintos.vehicles',
        ] as $route) {
            $this->get(route($route))
                ->assertOk()
                ->assertSee('Limpiar');
        }

        $this->get(route('precintos.custody'))
            ->assertOk()
            ->assertSee('Limpiar filtros');
    }

    public function test_purchase_form_prefills_authenticated_user_as_entry_person(): void
    {
        $user = User::factory()->create([
            'name' => 'Usuario que registra',
            'two_factor_enabled' => false,
        ]);
        $role = Role::findOrCreate('PRECINTOS_PURCHASE_FORM_TEST', 'web');
        $role->syncPermissions([
            Permission::findOrCreate('precintos.ver', 'web'),
            Permission::findOrCreate('precintos.registrar', 'web'),
        ]);
        $user->syncRoles([$role]);

        $this->actingAs($user)->withSession(['two_factor_verified' => true])
            ->get(route('precintos.purchases.create'))
            ->assertOk()
            ->assertSee('value="Usuario que registra"', false)
            ->assertSee('name="person"', false)
            ->assertSee('readonly', false);
    }

    public function test_regional_only_user_skips_customer_context_and_is_scoped_to_regional_view(): void
    {
        City::query()->firstOrCreate([
            'city_name' => 'MEDELLIN',
        ], [
            'city_store' => 'BODEGA MEDELLIN',
        ]);

        $user = User::factory()->create([
            'regional' => 'MEDELLIN',
            'two_factor_enabled' => false,
        ]);
        $role = Role::findOrCreate('PRECINTOS_REGIONAL_TEST', 'web');
        $role->syncPermissions([
            Permission::findOrCreate('precintos.salida_regional', 'web'),
        ]);
        $user->syncRoles([$role]);

        $this->actingAs($user)->withSession(['two_factor_verified' => true]);

        $this->get(route('precintos.regional'))
            ->assertOk()
            ->assertViewIs('precintos.regional')
            ->assertViewHas('userCityId', fn ($cityId) => (int) $cityId === (int) City::where('city_name', 'MEDELLIN')->value('city_id'));

        $this->get(route('dashboard'))
            ->assertRedirect(route('precintos.regional'));

        $this->get(route('precintos.index'))
            ->assertRedirect(route('precintos.regional'));

        $this->get(route('precintos.purchases'))
            ->assertRedirect(route('precintos.regional'));

    }

    public function test_precintos_admin_skips_customer_context_and_cannot_open_other_modules(): void
    {
        $user = User::factory()->create([
            'two_factor_enabled' => false,
        ]);
        $role = Role::findOrCreate('PRECINTOS ADMIN', 'web');
        $role->syncPermissions([
            Permission::findOrCreate('precintos.ver', 'web'),
            Permission::findOrCreate('precintos.administrar', 'web'),
        ]);
        $user->syncRoles([$role]);

        $this->actingAs($user)->withSession(['two_factor_verified' => true]);

        $this->get(route('precintos.index'))
            ->assertOk();

        $this->get(route('customer.context.index'))
            ->assertRedirect(route('precintos.index'));

        $this->get(route('dashboard'))
            ->assertRedirect(route('precintos.index'));

        $this->get(route('locations.index'))
            ->assertRedirect(route('precintos.index'));

        $this->get(route('customers.index'))
            ->assertRedirect(route('precintos.index'));

        $this->actingAs($user->fresh())->withSession(['two_factor_verified' => true])
            ->putJson(route('preferences.update'), [
                'theme_mode' => 'dark',
            ])
            ->assertOk();

        $this->assertSame('dark', $user->fresh()->theme_mode);
    }

    public function test_precintos_admin_with_customer_permissions_can_view_and_create_customers(): void
    {
        $user = User::factory()->create([
            'two_factor_enabled' => false,
        ]);
        $role = Role::findOrCreate('PRECINTOS ADMIN', 'web');
        $role->syncPermissions([
            Permission::findOrCreate('precintos.ver', 'web'),
            Permission::findOrCreate('precintos.administrar', 'web'),
            Permission::findOrCreate('customers.view', 'web'),
            Permission::findOrCreate('customers.manage', 'web'),
        ]);
        $user->syncRoles([$role]);

        $email = 'cliente-precintos-' . uniqid() . '@example.com';

        $this->actingAs($user->fresh())
            ->withSession(['two_factor_verified' => true])
            ->get(route('customers.index'))
            ->assertOk()
            ->assertSee('Gestión de Clientes')
            ->assertSee('El rol Precintos Admin solo puede crear clientes de tipo No aplica.')
            ->assertDontSee('btn btn-danger btn-sm deleteBtn', false);

        $this->actingAs($user->fresh())
            ->withSession(['two_factor_verified' => true])
            ->postJson(route('customers.store'), [
                'name' => 'Cliente creado por admin precintos',
                'email' => $email,
                'phone' => '3000000015',
                'address' => 'Calle 15',
                'customer_type' => 'NO_APLICA',
            ])
            ->assertOk()
            ->assertJson(['success' => 'Cliente creado correctamente']);

        $this->assertDatabaseHas('customers', [
            'email' => $email,
            'name' => 'Cliente creado por admin precintos',
            'customer_type' => 'NO_APLICA',
        ]);
    }

    public function test_precintos_admin_cannot_create_other_customer_types(): void
    {
        $user = User::factory()->create([
            'two_factor_enabled' => false,
        ]);
        $role = Role::findOrCreate('PRECINTOS ADMIN', 'web');
        $role->syncPermissions([
            Permission::findOrCreate('precintos.ver', 'web'),
            Permission::findOrCreate('precintos.administrar', 'web'),
            Permission::findOrCreate('customers.view', 'web'),
            Permission::findOrCreate('customers.manage', 'web'),
        ]);
        $user->syncRoles([$role]);

        foreach (['NORMAL', 'BODEGAJE'] as $index => $customerType) {
            $email = 'cliente-tipo-' . strtolower($customerType) . '-' . uniqid() . '@example.com';

            $this->actingAs($user->fresh())
                ->withSession(['two_factor_verified' => true])
                ->postJson(route('customers.store'), [
                    'name' => 'Cliente tipo restringido',
                    'email' => $email,
                    'phone' => '300000001' . $index,
                    'address' => 'Calle 17',
                    'customer_type' => $customerType,
                ])
                ->assertStatus(422)
                ->assertJsonValidationErrors('customer_type');

            $this->assertDatabaseMissing('customers', ['email' => $email]);
        }
    }

    public function test_precintos_admin_cannot_delete_customers_even_with_manage_permission(): void
    {
        $user = User::factory()->create([
            'two_factor_enabled' => false,
        ]);
        $role = Role::findOrCreate('PRECINTOS ADMIN', 'web');
        $role->syncPermissions([
            Permission::findOrCreate('precintos.ver', 'web'),
            Permission::findOrCreate('precintos.administrar', 'web'),
            Permission::findOrCreate('customers.view', 'web'),
            Permission::findOrCreate('customers.manage', 'web'),
        ]);
        $user->syncRoles([$role]);

        $customer = \App\Models\Customer::create([
            'name' => 'Cliente protegido precintos',
            'email' => 'cliente-protegido-' . uniqid() . '@example.com',
            'phone' => '3000000018',
            'address' => 'Calle 18',
            'customer_type' => \App\Models\Customer::TYPE_NORMAL,
            'is_warehouse_client' => false,
        ]);

        $this->actingAs($user->fresh())
            ->withSession(['two_factor_verified' => true])
            ->deleteJson(route('customers.destroy', ['customer_id' => $customer->customer_id]))
            ->assertForbidden()
            ->assertJson(['error' => 'El rol PRECINTOS_ADMIN no tiene permitido eliminar clientes.']);

        $this->assertDatabaseHas('customers', [
            'customer_id' => $customer->customer_id,
        ]);

        $this->actingAs($user->fresh())
            ->withSession(['two_factor_verified' => true])
            ->putJson(route('customers.update', ['customer_id' => $customer->customer_id]), [
                'name' => 'Cliente protegido actualizado',
                'email' => $customer->email,
                'phone' => $customer->phone,
                'address' => $customer->address,
                'customer_type' => 'BODEGAJE',
            ])
            ->assertOk();

        $this->assertDatabaseHas('customers', [
            'customer_id' => $customer->customer_id,
            'name' => 'Cliente protegido actualizado',
            'customer_type' => 'NORMAL',
        ]);
    }

    public function test_precintos_admin_with_only_customer_view_cannot_create_customers(): void
    {
        $user = User::factory()->create([
            'two_factor_enabled' => false,
        ]);
        $role = Role::findOrCreate('PRECINTOS ADMIN', 'web');
        $role->syncPermissions([
            Permission::findOrCreate('precintos.ver', 'web'),
            Permission::findOrCreate('precintos.administrar', 'web'),
            Permission::findOrCreate('customers.view', 'web'),
        ]);
        $user->syncRoles([$role]);

        $email = 'cliente-solo-ver-' . uniqid() . '@example.com';

        $this->actingAs($user->fresh())
            ->withSession(['two_factor_verified' => true])
            ->get(route('customers.index'))
            ->assertOk();

        $this->actingAs($user->fresh())
            ->withSession(['two_factor_verified' => true])
            ->postJson(route('customers.store'), [
                'name' => 'Cliente no autorizado',
                'email' => $email,
                'phone' => '3000000016',
                'address' => 'Calle 16',
                'customer_type' => 'NO_APLICA',
            ])
            ->assertForbidden();

        $this->assertDatabaseMissing('customers', ['email' => $email]);
    }
}
