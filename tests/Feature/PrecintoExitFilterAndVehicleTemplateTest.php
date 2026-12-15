<?php

namespace Tests\Feature;

use App\Models\City;
use App\Models\Customer;
use App\Models\PrecintoVehicle;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

class PrecintoExitFilterAndVehicleTemplateTest extends TestCase
{
    use DatabaseTransactions;

    public function test_exit_modal_includes_text_filters_for_clients_and_vehicles(): void
    {
        City::query()->firstOrCreate(
            ['city_name' => config('precintos.main_city', 'BOGOTA')],
            ['city_store' => 'BODEGA PRINCIPAL']
        );

        $customerName = 'Cliente Filtro ' . Str::upper(Str::random(8));
        Customer::create([
            'name' => $customerName,
            'email' => 'cliente-filtro-' . Str::lower(Str::random(8)) . '@example.com',
            'phone' => '3000000014',
            'address' => 'Calle 14',
            'customer_type' => Customer::TYPE_NORMAL,
            'is_warehouse_client' => false,
        ]);

        $plate = 'T' . chr(random_int(65, 90)) . chr(random_int(65, 90)) . str_pad((string) random_int(0, 999), 3, '0', STR_PAD_LEFT);
        while (PrecintoVehicle::query()->where('plate', $plate)->exists()) {
            $plate = 'T' . chr(random_int(65, 90)) . chr(random_int(65, 90)) . str_pad((string) random_int(0, 999), 3, '0', STR_PAD_LEFT);
        }
        PrecintoVehicle::create([
            'plate' => $plate,
            'driver' => 'Conductor Filtro',
            'status' => 'ACTIVO',
        ]);

        $user = User::factory()->create(['two_factor_enabled' => false]);
        $role = Role::findOrCreate('PRECINTOS_EXIT_FILTER_TEST', 'web');
        $role->syncPermissions([
            Permission::findOrCreate('precintos.ver', 'web'),
            Permission::findOrCreate('precintos.registrar', 'web'),
        ]);
        $user->syncRoles([$role]);

        $response = $this->actingAs($user->fresh())
            ->withSession(['two_factor_verified' => true])
            ->get(route('precintos.exits.create'))
            ->assertOk();

        $response->assertSee('exit-client-search', false);
        $response->assertSee('exit-vehicle-search', false);
        $response->assertSee('exit-client-results', false);
        $response->assertSee('exit-vehicle-results', false);
        $response->assertSee('exit-client-value', false);
        $response->assertSee('exit-vehicle-value', false);
        $response->assertSee('Escribe para buscar cliente...', false);
        $response->assertSee('Escribe para buscar placa o conductor...', false);
        $response->assertSee('createCombobox', false);
        $response->assertSee($customerName, false);
        $response->assertSee($plate, false);
    }

    public function test_precintos_admin_can_download_vehicle_template_without_import_permission(): void
    {
        $user = User::factory()->create(['two_factor_enabled' => false]);
        $role = Role::findOrCreate('PRECINTOS_ADMIN', 'web');
        $role->syncPermissions([
            Permission::findOrCreate('precintos.ver', 'web'),
            Permission::findOrCreate('precintos.administrar', 'web'),
        ]);
        $user->syncRoles([$role]);
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $this->actingAs($user->fresh())
            ->withSession(['two_factor_verified' => true])
            ->get(route('precintos.vehicles'))
            ->assertOk();

        $this->actingAs($user->fresh())
            ->withSession(['two_factor_verified' => true])
            ->get(route('precintos.vehicles.template'))
            ->assertOk()
            ->assertDownload('plantilla_vehiculos_precintos.xlsx');
    }

    public function test_vehicle_template_is_forbidden_without_admin_permission(): void
    {
        $user = User::factory()->create(['two_factor_enabled' => false]);
        $role = Role::findOrCreate('PRECINTOS_VIEW_ONLY_TEST', 'web');
        $role->syncPermissions([
            Permission::findOrCreate('precintos.ver', 'web'),
        ]);
        $user->syncRoles([$role]);
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $this->actingAs($user->fresh())
            ->withSession(['two_factor_verified' => true])
            ->get(route('precintos.vehicles.template'))
            ->assertForbidden();
    }
}
