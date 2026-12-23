<nav class="navbar-nav bg-white sidebar sidebar-light accordion" id="accordionSidebar" aria-label="Navegación principal">
    <a class="sidebar-brand d-flex align-items-center justify-content-center" href="https://www.glecolombia.com/">
        <div class="logo-container">
            <img src="/images/logo_ecommerce.png" alt="Logotipo" class="logo-image">
        </div>
    </a>

    <hr class="sidebar-divider">

    @php
        $isWarehouseOnly = auth()->check() && method_exists(auth()->user(), 'isWarehouseOnly')
            ? auth()->user()->isWarehouseOnly()
            : false;
        $isSupplyRequesterOnly = auth()->check() && method_exists(auth()->user(), 'isSupplyRequesterOnly')
            ? auth()->user()->isSupplyRequesterOnly()
            : false;
        $isSupplyAdminOnly = auth()->check() && method_exists(auth()->user(), 'isSupplyAdminOnly')
            ? auth()->user()->isSupplyAdminOnly()
            : false;
        $isPrecintoRegionalOnly = auth()->check() && method_exists(auth()->user(), 'isPrecintoRegionalOnly')
            ? auth()->user()->isPrecintoRegionalOnly()
            : false;
    @endphp

    @if($isWarehouseOnly)
        <div class="nav-item">
            <a class="nav-link d-flex flex-column align-items-center text-center" href="{{ route('warehouse.index') }}" aria-label="Bodega y trazabilidad">
                <i class="fas fa-warehouse"></i>
                <span>Bodega / Trazabilidad</span>
            </a>
        </div>
    @elseif($isSupplyAdminOnly)
        <div class="nav-item dropdown">
            <a class="nav-link dropdown-toggle d-flex flex-column align-items-center text-center" href="#"
                id="supplyOnlyDropdown" role="button" data-toggle="dropdown" aria-haspopup="true"
                aria-expanded="false" aria-label="Proveeduría">
                <i class="fas fa-clipboard-list"></i>
                <span>Proveeduria</span>
            </a>
            <div class="dropdown-menu" aria-labelledby="supplyOnlyDropdown">
                <a class="dropdown-item" href="{{ route('supplies.index') }}">
                    <i class="fas fa-dolly-flatbed"></i> Proveeduria
                </a>
                <a class="dropdown-item" href="{{ route('supplies.index', ['tab' => 'products']) }}">
                    <i class="fas fa-box-open"></i> Catalogo Proveeduria
                </a>
                <a class="dropdown-item" href="{{ route('supplies.issues.index') }}">
                    <i class="fas fa-file-export"></i> Solicitudes usuarios
                </a>
            </div>
        </div>
    @elseif($isSupplyRequesterOnly)
        <div class="nav-item">
            <a class="nav-link d-flex flex-column align-items-center text-center" href="{{ route('supplies.issues.index') }}" aria-label="Proveeduria">
                <i class="fas fa-clipboard-list"></i>
                <span>Proveeduria</span>
            </a>
        </div>
    @elseif($isPrecintoRegionalOnly)
        <div class="nav-item">
            <a class="nav-link d-flex flex-column align-items-center text-center" href="{{ route('precintos.regional') }}" aria-label="Precintos regionales">
                <i class="fas fa-link"></i>
                <span>Precintos regionales</span>
            </a>
        </div>
    @else
        @unless(session()->has('masivos'))
        @can('dashboard.view')
            <div class="nav-item">
                <a class="nav-link d-flex flex-column align-items-center text-center" href="{{ route('dashboard') }}" aria-label="Inicio">
                    <i class="fas fa-fw fa-tachometer-alt"></i>
                    <span>Inicio</span>
                </a>
            </div>
        @endcan

        @if(auth()->check() && !auth()->user()->hasRole('USUARIO_CLIENTE') && (auth()->user()->isSuperAdmin() || auth()->user()->canAny(['inventories.view', 'inventory.outputs.view', 'items.view', 'cities.view', 'customers.view'])))
            <div class="nav-item dropdown">
                <a class="nav-link dropdown-toggle d-flex flex-column align-items-center text-center" href="#"
                    id="ecommerceDropdown" role="button" data-toggle="dropdown" aria-haspopup="true"
                    aria-expanded="false" aria-label="E-commerce">
                    <i class="fas fa-store"></i>
                    <span>E-commerce</span>
                </a>
                <div class="dropdown-menu" aria-labelledby="ecommerceDropdown">
                    @can('inventories.view')
                        <a class="dropdown-item" href="{{ route('inventories.index') }}"><i class="fas fa-boxes"></i> Ingreso Productos</a>
                    @endcan
                    @can('inventory.outputs.view')
                        <a class="dropdown-item" href="{{ route('inventory-outputs.index') }}"><i class="fas fa-truck"></i> Salida Productos</a>
                    @endcan
                    @can('inventories.view')
                        <a class="dropdown-item" href="{{ route('inventories.create') }}"><i class="fas fa-box-open"></i> Devolucion_Retencion</a>
                    @endcan
                    @can('items.view')
                        <a class="dropdown-item" href="{{ route('items.index') }}"><i class="fas fa-archive"></i> Productos</a>
                    @endcan
                    @can('cities.view')
                        <a class="dropdown-item" href="{{ route('cities.index') }}"><i class="fas fa-city"></i> Bodegas</a>
                    @endcan
                    @can('customers.view')
                        <a class="dropdown-item" href="{{ route('customers.index') }}"><i class="fas fa-users"></i> Clientes</a>
                    @endcan
                </div>
            </div>
        @endif

        @if(auth()->check() && (auth()->user()->isSuperAdmin() || auth()->user()->can('supplies.admin') || auth()->user()->can('supplies.request')))
            <div class="nav-item dropdown">
                <a class="nav-link dropdown-toggle d-flex flex-column align-items-center text-center" href="#"
                    id="suppliesDropdown" role="button" data-toggle="dropdown" aria-haspopup="true"
                    aria-expanded="false" aria-label="Proveeduria">
                    <i class="fas fa-clipboard-list"></i>
                    <span>Proveeduria</span>
                </a>
                <div class="dropdown-menu" aria-labelledby="suppliesDropdown">
                    @if(auth()->user()->isSuperAdmin() || auth()->user()->can('supplies.admin'))
                        <a class="dropdown-item" href="{{ route('supplies.index') }}">
                            <i class="fas fa-dolly-flatbed"></i> Proveeduria
                        </a>
                        <a class="dropdown-item" href="{{ route('supplies.index', ['tab' => 'products']) }}">
                            <i class="fas fa-box-open"></i> Catalogo Proveeduria
                        </a>
                    @endif
                    @if(auth()->user()->isSuperAdmin() || auth()->user()->can('supplies.request'))
                        <a class="dropdown-item" href="{{ route('supplies.issues.index') }}">
                            <i class="fas fa-file-export"></i> Solicitudes usuarios
                        </a>
                    @endif
                </div>
            </div>
        @endif

        @if(auth()->check() && (auth()->user()->isSuperAdmin() || auth()->user()->can('locations.view') || auth()->user()->can('UBICACION')))
            <div class="nav-item">
                <a class="nav-link d-flex flex-column align-items-center text-center"
                    href="{{ route('locations.index') }}" aria-label="Ubicaciones">
                    <i class="fas fa-map-marker-alt"></i>
                    <span>Ubicaciones</span>
                </a>
            </div>
        @endif

        @if(auth()->check() && (auth()->user()->isSuperAdmin() || auth()->user()->can('warehouse.view') || auth()->user()->can('warehouse.manage')))
            <div class="nav-item">
                <a class="nav-link d-flex flex-column align-items-center text-center"
                    href="{{ route('warehouse.index') }}" aria-label="Bodega">
                    <i class="fas fa-warehouse"></i>
                    <span>Bodega</span>
                </a>
            </div>
        @endif

        @endunless
        @if(auth()->check() && (auth()->user()->isSuperAdmin() || auth()->user()->can('precintos.ver') || auth()->user()->can('precintos.salida_regional') || auth()->user()->can('precintos.administrar')))
            <div class="nav-item dropdown">
                <a class="nav-link dropdown-toggle d-flex flex-column align-items-center text-center" href="#"
                    id="precintosDropdown" role="button" data-toggle="dropdown" aria-haspopup="true"
                    aria-expanded="false" aria-label="Precintos">
                    <i class="fas fa-link"></i>
                    <span>Precintos</span>
                </a>
                <div class="dropdown-menu" aria-labelledby="precintosDropdown">
                    @if(auth()->user()->isSuperAdmin() || auth()->user()->can('precintos.ver') || auth()->user()->can('precintos.administrar'))
                        <a class="dropdown-item" href="{{ route('precintos.index') }}"><i class="fas fa-cubes"></i> Stock</a>
                        <a class="dropdown-item" href="{{ route('precintos.custody') }}"><i class="fas fa-shield-alt"></i> Inventario de bodega</a>
                        <a class="dropdown-item" href="{{ route('precintos.purchases') }}"><i class="fas fa-shopping-cart"></i> Compras</a>
                        <a class="dropdown-item" href="{{ route('precintos.movements') }}"><i class="fas fa-sign-out-alt"></i> Salidas</a>
                        @if(auth()->user()->isSuperAdmin() || auth()->user()->can('precintos.administrar'))
                            <a class="dropdown-item" href="{{ route('precintos.vehicles') }}"><i class="fas fa-car"></i> Placas y vehiculos</a>
                        @endif
                    @endif
                    @if(auth()->user()->isSuperAdmin() || auth()->user()->can('precintos.ver') || auth()->user()->can('precintos.salida_regional') || auth()->user()->can('precintos.administrar'))
                        <a class="dropdown-item" href="{{ route('precintos.regional') }}"><i class="fas fa-map-marker-alt"></i> Regionales</a>
                    @endif
                </div>
            </div>
        @endif

        @unless(session()->has('masivos'))
        @can('barcode.view')
            <div class="nav-item">
                <a class="nav-link d-flex flex-column align-items-center text-center"
                    href="{{ route('barcode.index') }}" aria-label="Codigos de barras">
                    <i class="fas fa-barcode"></i>
                    <span>Codigos de Barras</span>
                </a>
            </div>
        @endcan

        @can('picking.view')
            <div class="nav-item">
                <a class="nav-link d-flex flex-column align-items-center text-center"
                    href="{{ route('picking.index') }}" aria-label="Picking">
                    <i class="fas fa-dolly"></i>
                    <span>Picking</span>
                </a>
            </div>
        @endcan

        @can('messages.manage')
            <div class="nav-item">
                <a class="nav-link d-flex flex-column align-items-center text-center" href="{{ route('send.index') }}" aria-label="Mensajeria">
                    <i class="fas fa-sms"></i>
                    <span>Mensajeria</span>
                </a>
            </div>
        @endcan

        @if(auth()->check() && auth()->user()->isSuperAdmin())
            <div class="nav-item dropdown">
                <a class="nav-link dropdown-toggle d-flex flex-column align-items-center text-center" href="#"
                    id="usuariosDropdown" role="button" data-toggle="dropdown" aria-haspopup="true"
                    aria-expanded="false" aria-label="Usuarios">
                    <i class="fas fa-fw fa-users"></i>
                    <span>Usuarios</span>
                </a>
                <div class="dropdown-menu" aria-labelledby="usuariosDropdown">
                    <a class="dropdown-item" href="{{ route('roles.index') }}">
                        <i class="fas fa-fw fa-user-cog"></i> Roles
                    </a>
                    <a class="dropdown-item" href="{{ route('permissions.index') }}">
                        <i class="fas fa-fw fa-lock"></i> Permisos
                    </a>
                    <a class="dropdown-item" href="{{ route('admin.index') }}">
                        <i class="fas fa-fw fa-id-card"></i> Administrador
                    </a>
                    <a class="dropdown-item" href="{{ route('profiles.preferences.index') }}">
                        <i class="fas fa-fw fa-sliders-h"></i> Preferencias
                    </a>
                    <a class="dropdown-item icon-tooltip" href="{{ route('role_permissions.index') }}"
                        data-tooltip="Matriz de accesos por rol">
                        <i class="fas fa-fw fa-user-lock"></i> Matriz de accesos
                    </a>
                </div>
            </div>
        @endif
        @endunless
    @endif

    @if(auth()->check())
        <div class="nav-item">
            <a class="nav-link d-flex flex-column align-items-center text-center"
                href="{{ route('preferences.edit') }}" aria-label="Mis preferencias">
                <i class="fas fa-sliders-h"></i>
                <span>Mis preferencias</span>
            </a>
        </div>
    @endif
</nav>
