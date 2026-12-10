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

        $this->actingAs($user->fresh())->withSession(['two_factor_verified' => true])
            ->putJson(route('preferences.update'), [
                'theme_mode' => 'dark',
            ])
            ->assertOk();

        $this->assertSame('dark', $user->fresh()->theme_mode);
    }
}
