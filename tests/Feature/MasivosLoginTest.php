<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\MasivosAccess;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;

class MasivosLoginTest extends TestCase
{
    use DatabaseTransactions;

    private function account(bool $twoFactor = false): User
    {
        $user = User::factory()->create([
            'email' => 'test-'.uniqid().'@glecolombia.com',
            'regional' => 'CALI', 'is_active' => true, 'two_factor_enabled' => $twoFactor,
        ]);
        Http::preventStrayRequests();
        Http::fake([
            MasivosAccess::ORIGIN.'/api/sso/exchange' => Http::response([
                'grant' => str_repeat('b', 64), 'email' => $user->email, 'expires' => time() + 600,
            ]),
            MasivosAccess::ORIGIN.'/api/sso/check' => Http::response([], 403),
        ]);
        return $user;
    }

    private function enter()
    {
        return $this->withHeader('Origin', MasivosAccess::ORIGIN)->post('/sso/masivos', [
            'code' => str_repeat('a', 64), 'email' => 'ignored@glecolombia.com',
        ]);
    }

    public function test_regional_login_is_scoped_and_revocable(): void
    {
        $user = $this->account();
        $user->givePermissionTo(Permission::findOrCreate('precintos.salida_regional'));
        $this->enter()->assertRedirect(route('precintos.regional'));
        $this->assertAuthenticatedAs($user);
        $this->get(route('precintos.regional'))->assertOk();
        $this->get('/customers')->assertForbidden();
        $this->withSession(['masivos_checked' => 0])->get(route('precintos.regional'))->assertForbidden();
        $this->assertGuest();
    }

    public function test_second_factor_is_still_required(): void
    {
        config(['auth.two_factor_enabled' => true]);
        Mail::fake();
        $user = $this->account(true);
        $user->givePermissionTo(Permission::findOrCreate('precintos.ver'));
        $this->enter()->assertRedirect(route('two-factor.send-code'))->assertSessionHas('pending_2fa', true);
        $this->get(route('two-factor.send-code'))->assertRedirect(route('two-factor.show-code-form'));
        $this->get('/precintos')->assertRedirect(route('two-factor.show-code-form'));
        $this->post(route('two-factor.verify-code'), ['code' => session('two_factor_code')])
            ->assertRedirect(route('precintos.index'));
    }

    public function test_rejects_unknown_origin_or_missing_permission(): void
    {
        $this->account();
        $this->post('/sso/masivos', ['code' => str_repeat('a', 64)])->assertForbidden();
        Http::assertNothingSent();
        $this->enter()->assertForbidden();
        $this->assertGuest();
    }

    public function test_inactive_user_cannot_enter(): void
    {
        $user = $this->account();
        $user->givePermissionTo(Permission::findOrCreate('precintos.ver'));
        $user->update(['is_active' => false]);
        $this->enter()->assertForbidden();
        $this->assertGuest();
    }

    public function test_other_manual_login_is_not_replaced(): void
    {
        $this->account()->givePermissionTo(Permission::findOrCreate('precintos.ver'));
        $other = User::factory()->create(['is_active' => true]);
        $this->actingAs($other);
        $this->enter()->assertStatus(409);
        $this->assertAuthenticatedAs($other);
    }

    public function test_admin_lands_on_precintos_without_customer_context(): void
    {
        $user = $this->account();
        $user->givePermissionTo(Permission::findOrCreate('precintos.ver'));
        $user->givePermissionTo(Permission::findOrCreate('customers.view'));
        $this->enter()->assertRedirect(route('precintos.index'));
        $this->get('/precintos')->assertOk()->assertDontSee(route('customers.index'), false);
        $this->get('/customers')->assertForbidden();
    }
}
