<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Services\MasivosAccess;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class MasivosLoginController extends Controller
{
    public function __invoke(Request $request, MasivosAccess $access)
    {
        // The form comes from another origin and cannot carry Laravel's CSRF token.
        abort_unless($request->header('Origin') === MasivosAccess::ORIGIN, 403);
        $code = $request->post('code');
        abort_unless(is_string($code) && preg_match('/^[a-f0-9]{64}$/D', $code), 403);
        $grant = $access->exchange($code);
        abort_unless($grant, 403, 'Acceso vencido. Recarga Precintos desde Masivos.');

        $users = User::whereRaw('LOWER(TRIM(email)) = ?', [$grant['email']])->limit(2)->get();
        $user = $users->first();
        abort_unless($users->count() === 1 && $user->is_active
            && strtolower(trim($user->email)) === $grant['email']
            && ($user->isPrecintoRegionalOnly() || $user->can('precintos.ver')),
            403, 'No tienes acceso a Precintos. Consulta con el administrador.');

        $session = $request->session();
        $target = $user->isPrecintoRegionalOnly() ? 'precintos.regional' : 'precintos.index';
        if ($session->has('masivos') && Auth::check() && !Auth::user()->is($user)) {
            Auth::logout();
        }
        if (Auth::check()) {
            abort_unless(Auth::user()->is($user), 409, 'Cierra la otra sesión de E-commerce antes de continuar.');
            if ($session->has('masivos')) {
                $session->put('masivos', $grant);
                $session->put('masivos_checked', time() + 30);
            }
            return redirect()->route($target);
        }

        $session->invalidate();
        Auth::login($user);
        $session->regenerate();
        $session->put(['masivos' => $grant, 'masivos_checked' => time() + 30, 'login_time' => now()]);
        if ($user->requiresTwoFactorAuthentication()) {
            $session->put(['pending_2fa' => true, 'login_email' => $user->email, 'two_factor_verified' => false]);
            return redirect()->route('two-factor.send-code');
        }
        return redirect()->route($target);
    }
}
