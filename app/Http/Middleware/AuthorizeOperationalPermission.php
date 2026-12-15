<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;

class AuthorizeOperationalPermission
{
    public function handle(Request $request, Closure $next)
    {
        $user = $request->user();

        if (!$user || $user->isSuperAdmin()) {
            return $next($request);
        }

        if ($user->isPrecintoAdminOnly()) {
            $routeName = $request->route()?->getName();
            $canAccessCustomers = $routeName
                && str_starts_with($routeName, 'customers.')
                && ($user->can('customers.view') || $user->can('customers.manage'));

            $allowed = $routeName && (
                str_starts_with($routeName, 'precintos.')
                || $canAccessCustomers
                || in_array($routeName, [
                    'logout',
                    'two-factor.send-code',
                    'two-factor.show-code-form',
                    'two-factor.verify-code',
                    'preferences.edit',
                    'preferences.update',
                ], true)
            );

            if (!$allowed) {
                if ($request->expectsJson()) {
                    return response()->json([
                        'message' => 'Tu acceso esta restringido al modulo Precintos.',
                    ], 403);
                }

                return redirect()->route('precintos.index');
            }
        }

        if ($user->isPrecintoRegionalOnly()) {
            $routeName = $request->route()?->getName();
            $allowed = in_array($routeName, [
                'logout',
                'two-factor.send-code',
                'two-factor.show-code-form',
                'two-factor.verify-code',
                'precintos.exits.store',
                'precintos.groups.seals',
                'precintos.support',
                'precintos.support.download',
                'precintos.acta.download',
                'precintos.regional.receive',
                'precintos.regional.receive.legacy',
                'preferences.edit',
                'preferences.update',
            ], true)
                || $routeName === 'precintos.regional';

            if (!$allowed) {
                return redirect()->route('precintos.regional');
            }
        }

        $permission = $this->requiredPermission($request);

        if (!$permission || $user->can($permission)) {
            return $next($request);
        }

        $message = 'No tienes permiso para usar esta funcionalidad.';

        if ($request->expectsJson()) {
            return response()->json(['message' => $message], 403);
        }

        abort(403, $message);
    }

    private function requiredPermission(Request $request): ?string
    {
        $user = $request->user();
        $path = trim($request->path(), '/');
        $method = $request->method();

        if (str_starts_with($path, 'dashboard')) {
            return 'dashboard.view';
        }

        if (str_starts_with($path, 'locations')) {
            return $method === 'GET' ? 'locations.view' : 'locations.manage';
        }

        if (str_starts_with($path, 'items')) {
            return $method === 'GET' ? 'items.view' : 'items.manage';
        }

        if (str_starts_with($path, 'cities')) {
            return $method === 'GET' ? 'cities.view' : 'cities.manage';
        }

        if (str_starts_with($path, 'customers')) {
            return $method === 'GET' ? 'customers.view' : 'customers.manage';
        }

        if (str_starts_with($path, 'inventory-outputs')) {
            if (str_contains($path, 'import')) {
                return 'inventory.outputs.import';
            }

            if (str_contains($path, 'export') || str_contains($path, 'template')) {
                return 'inventory.outputs.export';
            }

            return $method === 'GET' ? 'inventory.outputs.view' : 'inventory.outputs.manage';
        }

        if (str_starts_with($path, 'inventories')) {
            if (str_contains($path, 'import')) {
                return 'inventories.import';
            }

            if (str_contains($path, 'export')) {
                return 'inventories.export';
            }

            return $method === 'GET' ? 'inventories.view' : 'inventories.manage';
        }

        if (str_starts_with($path, 'inventario-fisico')) {
            if (str_contains($path, 'importar') || str_contains($path, 'importaciones') || str_contains($path, 'plantilla')) {
                return 'physical.import';
            }

            if (str_contains($path, 'exportar')) {
                return 'physical.export';
            }

            if (str_contains($path, 'reconciliar')) {
                return 'physical.manage';
            }

            return $method === 'GET' ? 'physical.view' : 'physical.manage';
        }

        if (str_starts_with($path, 'precintos')) {
            if (str_starts_with($path, 'precintos/vehiculos')) {
                return 'precintos.administrar';
            }

            if (str_contains($path, 'importar') || str_contains($path, 'importaciones') || str_contains($path, 'plantilla')) {
                return 'precintos.importar';
            }

            if (str_contains($path, 'exportar')) {
                return 'precintos.administrar';
            }

            if (str_contains($path, 'regionales') && $method === 'GET'
                && $user?->can('precintos.salida_regional')
                && !$user?->can('precintos.ver')) {
                return 'precintos.salida_regional';
            }


            if (str_contains($path, 'regionales') && $method !== 'GET') {
                return 'precintos.salida_regional';
            }

            if (str_contains($path, 'grupos')) {
                if ($user?->can('precintos.administrar')) {
                    return 'precintos.administrar';
                }

                return $user?->can('precintos.salida_regional') && !$user?->can('precintos.ver')
                    ? 'precintos.salida_regional'
                    : 'precintos.ver';
            }

            if (str_contains($path, 'compras') || str_contains($path, 'salidas') || str_contains($path, 'soportes')) {
                if ($method !== 'GET'
                    && (str_contains($path, 'salidas') || str_contains($path, 'soportes'))
                    && $user?->can('precintos.administrar')) {
                    return 'precintos.administrar';
                }

                if ($method !== 'GET'
                    && (str_contains($path, 'salidas') || str_contains($path, 'soportes'))
                    && $user?->can('precintos.salida_regional')
                    && !$user?->can('precintos.registrar')) {
                    return 'precintos.salida_regional';
                }

                return $method === 'GET' ? 'precintos.ver' : 'precintos.registrar';
            }

            return $method === 'GET' ? 'precintos.ver' : 'precintos.registrar';
        }

        if (str_starts_with($path, 'barcode')) {
            return $method === 'GET' ? 'barcode.view' : 'barcode.manage';
        }

        if (str_starts_with($path, 'picking')) {
            return $method === 'GET' ? 'picking.view' : 'picking.manage';
        }

        if (str_starts_with($path, 'send')) {
            return 'messages.manage';
        }

        return null;
    }
}
