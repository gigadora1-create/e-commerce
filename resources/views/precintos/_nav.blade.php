@php
    $tabs = [
        ['route' => 'precintos.index', 'label' => 'Stock', 'icon' => 'fa-cubes', 'permission' => 'precintos.ver', 'active' => ['precintos.index']],
        ['route' => 'precintos.custody', 'label' => 'Inventario de bodega', 'icon' => 'fa-shield-alt', 'permission' => 'precintos.ver', 'active' => ['precintos.custody', 'precintos.custody.*']],
        ['route' => 'precintos.purchases', 'label' => 'Compras', 'icon' => 'fa-shopping-cart', 'permission' => 'precintos.ver', 'active' => ['precintos.purchases', 'precintos.purchases.*']],
        ['route' => 'precintos.regional', 'label' => 'Regionales', 'icon' => 'fa-map-marker-alt', 'permission' => 'precintos.ver', 'active' => ['precintos.regional', 'precintos.regional.*']],
        ['route' => 'precintos.movements', 'label' => 'Salidas', 'icon' => 'fa-sign-out-alt', 'permission' => 'precintos.ver', 'active' => ['precintos.movements', 'precintos.exits.*']],
        ['route' => 'precintos.vehicles', 'label' => 'Placas y vehiculos', 'icon' => 'fa-car', 'permission' => 'precintos.administrar', 'active' => ['precintos.vehicles', 'precintos.vehicles.*']],
    ];
@endphp

<nav class="precinto-nav d-flex flex-wrap gap-2 mb-3" aria-label="Navegacion del modulo de precintos">
    @foreach($tabs as $tab)
        @php($regionalOnly = auth()->check() && method_exists(auth()->user(), 'isPrecintoRegionalOnly') && auth()->user()->isPrecintoRegionalOnly())
        @if(\Illuminate\Support\Facades\Route::has($tab['route']) && auth()->check() && (!$regionalOnly || $tab['route'] === 'precintos.regional') && (auth()->user()->isSuperAdmin() || auth()->user()->can($tab['permission']) || ($tab['route'] === 'precintos.regional' && auth()->user()->can('precintos.salida_regional'))))
            @php($isActive = request()->routeIs($tab['active'] ?? $tab['route']))
            <a href="{{ route($tab['route']) }}"
               class="btn btn-sm {{ $isActive ? 'btn-primary active' : 'btn-outline-secondary' }}"
               @if($isActive) aria-current="page" @endif>
                <i class="fas {{ $tab['icon'] }} me-1"></i>{{ $tab['label'] }}
            </a>
        @endif
    @endforeach
</nav>
