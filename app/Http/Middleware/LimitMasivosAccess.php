<?php

namespace App\Http\Middleware;

use App\Services\MasivosAccess;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class LimitMasivosAccess
{
    public function handle(Request $request, Closure $next)
    {
        $session = $request->session();
        $grant = $session->get('masivos');
        if (!$grant || $request->routeIs('logout', 'masivos.login')) {
            return $next($request);
        }
        $user = $request->user();
        $needsCheck = $session->get('masivos_checked', 0) <= time();
        if (!$user?->is_active || strtolower(trim($user->email)) !== $grant['email']
            || (!$user->isPrecintoRegionalOnly() && !$user->can('precintos.ver')) || $grant['expires'] <= time()
            || ($needsCheck && !app(MasivosAccess::class)->active($grant))) {
            Auth::logout();
            $session->invalidate();
            abort(403, 'Sesión finalizada. Vuelve a entrar desde Masivos.');
        }
        if ($needsCheck) {
            $session->put('masivos_checked', time() + 30);
        }
        abort_unless($request->routeIs('precintos.*', 'two-factor.*'), 403, 'Esta sesión solo permite usar Precintos.');
        return $next($request);
    }
}
