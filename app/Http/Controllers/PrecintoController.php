<?php

namespace App\Http\Controllers;

use App\Models\City;
use App\Models\Customer;
use App\Models\Precinto;
use App\Models\PrecintoDamageReport;
use App\Models\PrecintoMovement;
use App\Models\PrecintoPackage;
use App\Models\PrecintoPurchaseGroup;
use App\Models\PrecintoPurchase;
use App\Models\PrecintoProduct;
use App\Models\PrecintoRequester;
use App\Models\PrecintoVehicle;
use App\Services\Precintos\PrecintoMovementService;
use App\Services\Precintos\PrecintoActaService;
use App\Services\Precintos\PrecintoNormalizer;
use App\Services\Precintos\PrecintoDamageService;
use App\Services\Precintos\PrecintoQrService;
use App\Services\Precintos\PrecintoStockService;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

class PrecintoController extends Controller
{
    public function index(Request $request, PrecintoStockService $stock)
    {
        $filters = $this->filters($request);
        $this->scopeToUserCity($filters);

        $detailRows = $stock->rows($filters);
        $rows = $stock->regionalCategoryRows($detailRows);
        $regionalSummary = $rows->groupBy('city_name')->map(function ($cityRows, $cityName) {
            return [
                'name' => $cityName,
                'available' => (int) $cityRows->sum('seals_available'),
                'entries' => (int) $cityRows->sum('entries'),
                'outbound' => (int) $cityRows->sum('outbound'),
                'transfers' => (int) $cityRows->sum('transfers_out'),
                'pending_receipt' => (int) $cityRows->sum('pending_regional'),
                'pending_support' => (int) $cityRows->sum('pending_support'),
            ];
        })->values();
        $rowsPage = new LengthAwarePaginator(
            $rows->forPage((int) $request->input('page', 1), 10)->values(),
            $rows->count(),
            10,
            (int) $request->input('page', 1),
            [
                'path' => $request->url(),
                'query' => $request->query(),
            ]
        );

        return view('precintos.index', [
            'rows' => $rowsPage,
            'metrics' => $stock->metrics($rows, $filters),
            'regionalSummary' => $regionalSummary,
            'reference' => $stock->referenceComparison($detailRows),
            'products' => $this->products(),
            'cities' => $this->cities(),
            'filters' => $filters,
            ...$this->exitOptions(),
        ]);
    }

    public function movements(Request $request, PrecintoStockService $stock)
    {
        $filters = $this->filters($request);
        $this->scopeToUserCity($filters);

        // Precintos Admin ve todas; cada usuario regional queda limitado a su ciudad.
        $filters['roles'] = !empty($filters['role'])
            ? [$filters['role']]
            : [PrecintoMovement::ROLE_CLIENT, PrecintoMovement::ROLE_PLATE];

        return view('precintos.movements', [
            'movements' => $stock->movements($filters, 10),
            'products' => $this->products(),
            'cities' => $this->cities(),
            'filters' => $filters,
            ...$this->exitOptions(),
        ]);
    }

    public function custody(Request $request, PrecintoStockService $stock)
    {
        $filters = $this->filters($request);
        $this->scopeToUserCity($filters);

        // El administrador necesita la trazabilidad completa: traslado regional,
        // salida a cliente/placa y soporte asociado al mismo precinto.
        $regionalFilters = [];
        if (!empty($filters['city_id'])) {
            $regionalFilters['city_id'] = $filters['city_id'];
        }
        if (!empty($filters['search'])) {
            $regionalFilters['search'] = $filters['search'];
        }
        $regionalFilters['regional_page'] = $request->input('regional_page', 1);

        return view('precintos.custody', [
            'groups' => $stock->custody($filters, 10, 'groups_page'),
            'regionalMovements' => $stock->regionalTrace($regionalFilters, 10),
            'damageReports' => PrecintoDamageReport::query()
                ->with([
                    'reporter:id,name',
                    'precinto.purchaseGroup:id,type,code',
                    'precinto.currentCity:city_id,city_name',
                ])
                ->when(!empty($filters['city_id']), fn ($query) => $query->whereHas(
                    'precinto',
                    fn ($seal) => $seal->where('current_city_id', $filters['city_id'])
                ))
                ->when(!empty($filters['search']), function ($query) use ($filters) {
                    $term = trim($filters['search']);
                    $like = '%' . $term . '%';
                    $query->where(function ($subQuery) use ($term, $like) {
                        $subQuery->where('serial', $term)
                            ->orWhereHas('precinto.purchaseGroup', fn ($group) => $group->where('code', 'like', $like));
                    });
                })
                ->latest('reported_at')
                ->limit(100)
                ->get(),
            'cities' => $this->cities(),
            'filters' => $filters,
            'canSeeAll' => $this->userCanSeeAll(),
            'exportProducts' => $this->products(),
            'exportCustomers' => Customer::query()->orderBy('name')->get(['customer_id', 'name']),
            'exportGroups' => PrecintoPurchaseGroup::query()
                ->with('purchase:id,product_id')
                ->where('status', 'CERRADA')
                ->orderBy('code')
                ->get(['id', 'purchase_id', 'type', 'code']),
            ...$this->exitOptions(),
        ]);
    }

    public function downloadCustodyManualLegacy()
    {
        $path = public_path('images/CONTROL Y ASIGNACIÓN DE PRECINTOS V2.pdf');
        abort_unless(is_file($path), 404, 'El manual de control no está disponible.');

        return response()->download($path, 'control_asignacion_precintos_v2.pdf', [
            'Content-Type' => 'application/pdf',
        ]);
    }

    public function downloadCustodyManual()
    {
        $matches = glob(public_path('images/CONTROL Y ASIGN* V2.pdf')) ?: [];
        $path = $matches[0] ?? null;
        abort_unless($path && is_file($path), 404, 'El documento de control no está disponible.');

        return response()->download($path, 'control_asignacion_precintos_v2.pdf', [
            'Content-Type' => 'application/pdf',
        ]);
    }

    public function reportDamage(Request $request, PrecintoDamageService $damage)
    {
        abort_unless($this->userCanSeeAll(), 403);

        $data = $request->validate([
            'serials' => ['required', 'string', 'max:200000'],
            'reason' => ['required', 'string', 'max:150'],
            'type' => ['nullable', 'in:DANADO,PERDIDA'],
            'document' => ['nullable', 'file', 'mimes:pdf,jpg,jpeg,png,webp,doc,docx', 'max:10240'],
        ]);

        $type = $data['type'] ?? PrecintoDamageReport::TYPE_DAMAGED;
        $documentPath = null;
        $documentName = null;

        if ($request->hasFile('document')) {
            $file = $request->file('document');
            $documentName = $file->getClientOriginalName();
            $documentPath = $file->store('precintos_bajas', 'public');
        }

        try {
            $count = $damage->report(
                $data['serials'],
                $data['reason'],
                null,
                $request->user()->id,
                $type,
                $documentPath,
                $documentName
            );
        } catch (\InvalidArgumentException $exception) {
            if ($documentPath) {
                Storage::disk('public')->delete($documentPath);
            }

            return back()->withInput()->withErrors(['serials' => $exception->getMessage()]);
        }

        if ($count === 0 && $documentPath) {
            Storage::disk('public')->delete($documentPath);
        }

        $label = $type === PrecintoDamageReport::TYPE_LOST ? 'pérdida/hurto' : 'daño';
        $message = "Se dieron de baja {$count} precinto(s) por {$label}.";
        if ($documentPath && $count > 0) {
            $message .= ' Documento de baja adjuntado.';
        }

        return back()->with('success', $message);
    }

    public function downloadDamageDocument(Request $request, PrecintoDamageReport $report)
    {
        abort_unless($this->userCanSeeAll(), 403);

        $disk = Storage::disk('public');
        abort_unless($report->document_path && $disk->exists($report->document_path), 404);

        return $disk->download(
            $report->document_path,
            $report->document_name ?: basename($report->document_path)
        );
    }

    public function downloadSupport(Request $request, PrecintoMovement $movement)
    {
        abort_unless($this->userCanSeeAll() || $request->user()?->can('precintos.ver'), 403);
        abort_unless($movement->support_file_path, 404);

        if (!$this->userCanSeeAll()) {
            $cityId = $this->userCityId();
            abort_unless($cityId && (int) $movement->city_out_id === (int) $cityId, 403);
        }

        $disk = Storage::disk('public');
        abort_unless($disk->exists($movement->support_file_path), 404);

        return $disk->download(
            $movement->support_file_path,
            $movement->support_file_name ?: basename($movement->support_file_path)
        );
    }

    public function purchases(Request $request, PrecintoStockService $stock)
    {
        $filters = $this->filters($request);

        return view('precintos.purchases', [
            'purchases' => $stock->purchases($filters, 10),
            'products' => $this->products(),
            'cities' => $this->cities(),
            'filters' => $filters,
        ]);
    }

    public function downloadPurchaseQr(Request $request, PrecintoQrService $qr)
    {
        abort_unless($request->user()?->can('precintos.registrar') || $this->userCanSeeAll(), 403);

        $data = $request->validate([
            'serials' => ['required', 'string', 'max:200000'],
            'mode' => ['nullable', 'in:combined,individual'],
        ]);

        $labels = $qr->labelsFromText($data['serials'])['labels'];
        abort_if($labels->isEmpty(), 422, 'Ingrese al menos un texto para generar el QR.');

        if (($data['mode'] ?? 'combined') === 'combined') {
            return Pdf::loadView('precintos.qr_pdf', ['labels' => $labels])
                ->setPaper('letter')
                ->download('precintos_qr_' . now()->format('Ymd_His') . '.pdf');
        }

        abort_unless(class_exists(\ZipArchive::class), 500, 'La extensión ZIP no está disponible en el servidor.');

        $zipPath = tempnam(storage_path('app'), 'precintos_qr_') . '.zip';
        $zip = new \ZipArchive();
        abort_unless($zip->open($zipPath, \ZipArchive::CREATE | \ZipArchive::OVERWRITE) === true, 500, 'No fue posible preparar la descarga.');

        foreach ($labels->groupBy('package') as $package => $packageLabels) {
            $pdf = Pdf::loadView('precintos.qr_pdf', ['labels' => $packageLabels->values()])->setPaper('letter');
            $safePackage = preg_replace('/[^A-Za-z0-9_-]+/', '_', (string) $package) ?: 'empaque';
            $zip->addFromString('precintos_qr_' . $safePackage . '.pdf', $pdf->output());
        }

        $zip->close();

        return response()->download($zipPath, 'precintos_qr_empaques_' . now()->format('Ymd_His') . '.zip')->deleteFileAfterSend(true);
    }

    public function createPurchase()
    {
        return view('precintos.purchase_create', [
            'products' => $this->products(),
            'mainCity' => app(PrecintoMovementService::class)->mainCity(),
            'nextCodes' => [
                'CAJA' => app(PrecintoMovementService::class)->nextGroupCode('CAJA'),
                'BOLSA' => app(PrecintoMovementService::class)->nextGroupCode('BOLSA'),
            ],
        ]);
    }

    public function storePurchase(Request $request, PrecintoMovementService $movements)
    {
        $data = $request->validate([
            'product_id' => 'required|integer|exists:precinto_products,id',
            'packaging_type' => 'nullable|in:CAJA,BOLSA',
            'city_id' => 'required|string|max:100',
            'date' => 'required|date|before_or_equal:today',
            'type' => 'required|in:COMPRA,INVENTARIO_INICIAL',
            'person' => 'nullable|string|max:150',
            'groups' => 'required|array|min:1|max:100',
            'groups.*.code' => 'required|string|max:80',
            'groups.*.type' => 'required|in:CAJA,BOLSA',
            'groups.*.serials' => 'required|string|max:200000',
            'notes' => 'nullable|string|max:2000',
        ]);

        $data['person'] = $request->user()->name;
        $data['created_by'] = auth()->id();
        $data['audit'] = true;

        $product = PrecintoProduct::query()->findOrFail($data['product_id']);
        $data['packaging_type'] = $product->packaging_type;
        $data['groups'] = collect($data['groups'])
            ->map(fn (array $group) => array_merge($group, ['type' => $product->packaging_type]))
            ->all();

        $purchase = $movements->registerPurchase($data);

        if ($request->boolean('finalize')) {
            $purchase->update([
                'status' => 'CERRADA',
                'closed_at' => now(),
                'closed_by' => auth()->id(),
            ]);
            $purchase->groups()->where('status', 'ABIERTA')->update(['status' => 'CERRADA']);
        }

        return redirect()
            ->route('precintos.purchases')
            ->with('success', "Compra #{$purchase->id} registrada. Se generaron los seriales del rango cuando aplicaba.");
    }

    public function createExit()
    {
        return view('precintos.exit_create', [
            'autoOpenExit' => true,
            ...$this->exitOptions(),
        ]);
    }

    /**
     * Precintos disponibles dentro de un empaque para el rol y regional indicados.
     * Alimenta el selector individual de salidas del modal.
     */
    public function groupSeals(Request $request, PrecintoPurchaseGroup $group)
    {
        $user = $request->user();
        abort_unless(
            $this->userCanSeeAll()
                || $user?->can('precintos.ver')
                || $user?->can('precintos.registrar')
                || $user?->can('precintos.salida_regional'),
            403
        );

        $role = $request->input('role', PrecintoMovement::ROLE_CLIENT);
        abort_unless(in_array($role, [
            PrecintoMovement::ROLE_CLIENT,
            PrecintoMovement::ROLE_PLATE,
            PrecintoMovement::ROLE_REGIONAL,
        ], true), 422);
        $originName = $request->input('origin_city_id');
        $origin = $originName ? app(PrecintoMovementService::class)->findCity($originName) : null;

        if (!$this->userCanSeeAll()) {
            $userCityId = $this->userCityId();
            abort_unless($userCityId, 403, 'El usuario no tiene una regional asignada.');
            $origin = $this->cities()->firstWhere('city_id', $userCityId);
        }

        $query = $group->seals()
            ->with('product:id,code,description')
            ->when($origin, fn ($builder) => $builder->where('current_city_id', $origin->city_id));

        if ($role === PrecintoMovement::ROLE_REGIONAL) {
            $query->where('status', Precinto::STATUS_AVAILABLE)
                ->where('storage_zone', Precinto::ZONE_BLOCKS);
        } else {
            $query->where('status', Precinto::STATUS_IN_REGIONAL)
                ->where('storage_zone', Precinto::ZONE_REGIONAL)
                ->whereDoesntHave('movements', fn ($movement) => $movement
                    ->whereIn('role', [PrecintoMovement::ROLE_CLIENT, PrecintoMovement::ROLE_PLATE])
                    ->whereNotNull('city_out_id'));
        }

        $seals = $query
            ->orderBy('serial_normalized')
            ->get(['id', 'product_id', 'purchase_group_id', 'serial', 'serial_normalized', 'status', 'current_city_id', 'storage_zone'])
            ->map(fn (Precinto $seal) => [
            'id' => $seal->id,
            'serial' => $seal->serial,
            'status' => $seal->status,
            ])->values();

        return response()->json([
            'group' => [
                'id' => $group->id,
                'code' => $group->code,
                'type' => $group->type_label,
            ],
            'seals' => $seals,
            'count' => $seals->count(),
        ]);
    }

    public function storeExit(Request $request, PrecintoMovementService $movements)
    {
        $user = $request->user();
        abort_unless(
            $this->userCanSeeAll()
                || $user?->can('precintos.registrar')
                || $user?->can('precintos.salida_regional'),
            403
        );

        $data = $request->validate([
            'product_id' => 'required|integer|exists:precinto_products,id',
            'package_id' => 'nullable|integer|exists:precinto_packages,id',
            'purchase_group_id' => 'nullable|integer|exists:precinto_purchase_groups,id',
            'origin_city_id' => 'required|string|max:100',
            'destination_city_id' => 'nullable|string|max:100',
            'role' => 'required|in:CLIENTE,PLACA',
            'customer_id' => 'nullable|integer|exists:customers,customer_id',
            'vehicle_plate' => 'nullable|string|max:20',
            'requester_name' => 'nullable|string|max:150',
            'authorized_by' => 'nullable|string|max:150',
            'date' => 'required|date|before_or_equal:today',
            'serial_from' => 'nullable|string|max:100',
            'serial_to' => 'nullable|string|max:100',
            'serials' => 'nullable|string|max:200000',
            'route_origin' => 'nullable|string|max:255',
            'route_destination' => 'nullable|string|max:255',
            'support_returned' => 'nullable|boolean',
            'notes' => 'nullable|string|max:2000',
        ]);

        if ($data['role'] === PrecintoMovement::ROLE_PLATE) {
            $data['vehicle_plate'] = PrecintoNormalizer::plate($data['vehicle_plate'] ?? '');
        }

        if (!$this->userCanSeeAll()) {
            if ($data['role'] === PrecintoMovement::ROLE_REGIONAL) {
                throw ValidationException::withMessages(['role' => 'Los usuarios regionales solo pueden registrar salidas a cliente o placa.']);
            }

            $userCity = $this->cities()->firstWhere('city_id', $this->userCityId());
            if (!$userCity) {
                throw ValidationException::withMessages(['origin_city_id' => 'Tu usuario no tiene una regional asignada.']);
            }

            $data['origin_city_id'] = $userCity->city_name;
        }

        $data['support_returned'] = $request->boolean('support_returned');
        $data['created_by'] = auth()->id();

        try {
            $created = $movements->registerExit($data);
            $acta = null;
            try {
                $acta = app(PrecintoActaService::class)->generate($created);
            } catch (\Throwable $actaException) {
                report($actaException);
            }

            $target = $request->user()?->isPrecintoRegionalOnly()
                ? 'precintos.regional'
                : 'precintos.movements';

            return redirect()
                ->route($target)
                ->with('success', "Salida registrada para {$created->count()} precinto(s).")
                ->with('acta', $acta);
        } catch (ValidationException $exception) {
            throw $exception;
        } catch (\Throwable $exception) {
            return back()
                ->withInput()
                ->withErrors(['general' => 'No se pudo registrar la salida: ' . $exception->getMessage()]);
        }
    }

    public function downloadActa(Request $request, PrecintoMovement $movement)
    {
        abort_unless(
            $this->userCanSeeAll()
                || $request->user()?->can('precintos.ver')
                || $request->user()?->can('precintos.registrar')
                || $request->user()?->can('precintos.salida_regional'),
            403
        );
        if (!$this->userCanSeeAll()) {
            $cityId = $this->userCityId();
            abort_unless($cityId && ((int) $movement->city_out_id === (int) $cityId || (int) $movement->destination_city_id === (int) $cityId), 403);
        }

        // The DOCX is the source document approved by operations and preserves
        // its exact Word layout. Keep PDF only as a fallback for legacy records.
        $downloadPath = $movement->acta_file_path ?: $movement->acta_pdf_file_path;
        $downloadName = $movement->acta_file_name ?: $movement->acta_pdf_file_name;
        abort_unless($downloadPath, 404);

        $disk = Storage::disk('public');
        abort_unless($disk->exists($downloadPath), 404);

        return response()->download(
            $disk->path($downloadPath),
            $downloadName ?: basename($downloadPath),
            ['Content-Type' => str_ends_with(strtolower($downloadPath), '.pdf')
                ? 'application/pdf'
                : 'application/vnd.openxmlformats-officedocument.wordprocessingml.document']
        );
    }

    public function closePurchase(PrecintoPurchase $purchase)
    {
        if ($purchase->status === 'CERRADA') {
            return back()->with('success', "La compra #{$purchase->id} ya estaba cerrada.");
        }

        $groups = $purchase->groups()->get();
        if ($groups->isEmpty() || $groups->sum('quantity') < 1) {
            return back()->withErrors(['purchase' => 'No se puede cerrar la compra sin agrupaciones y precintos registrados.']);
        }

        $purchase->update([
            'status' => 'CERRADA',
            'closed_at' => now(),
            'closed_by' => auth()->id(),
        ]);

        $purchase->groups()->where('status', 'ABIERTA')->update(['status' => 'CERRADA']);

        return back()->with('success', "Compra #{$purchase->id} cerrada y disponible en Bloqueos.");
    }

    public function transferGroup(Request $request, PrecintoMovementService $movements)
    {
        abort_unless($this->userCanSeeAll(), 403);

        $data = $request->validate([
            'group_id' => 'nullable|integer|exists:precinto_purchase_groups,id',
            'group_ids' => 'nullable|array|min:1|max:100',
            'group_ids.*' => 'integer|exists:precinto_purchase_groups,id',
            'origin_city_id' => 'required|string|max:100',
            'destination_city_id' => 'required|string|max:100',
            'requester_name' => 'required|string|max:150',
            'date' => 'required|date|before_or_equal:today',
            'notes' => 'nullable|string|max:2000',
        ]);
        $groupIds = collect($data['group_ids'] ?? ($data['group_id'] ?? null))
            ->filter()
            ->map(fn ($id) => (int) $id)
            ->unique()
            ->values();
        if ($groupIds->isEmpty()) {
            throw ValidationException::withMessages(['group_ids' => 'Seleccione al menos un empaque.']);
        }
        $data['created_by'] = auth()->id();

        $created = $movements->transferGroups($groupIds->all(), $data);
        $acta = null;
        try {
            $acta = app(PrecintoActaService::class)->generate($created);
        } catch (\Throwable $actaException) {
            report($actaException);
        }

        return back()
            ->with('success', "Traslado registrado con {$created->count()} precinto(s) en {$groupIds->count()} empaque(s). Pendiente de recibo en la regional.")
            ->with('acta', $acta);
    }

    public function support(Request $request, PrecintoMovementService $movements)
    {
        $user = $request->user();
        abort_unless(
            $this->userCanSeeAll()
                || $user?->can('precintos.registrar')
                || $user?->can('precintos.salida_regional'),
            403
        );

        $data = $request->validate([
            'movement_ids' => 'required|array|min:1',
            'movement_ids.*' => 'integer|exists:precinto_movements,id',
            'support_date' => 'nullable|date|before_or_equal:today',
            'support_file' => 'required|file|mimes:pdf,xlsx,xls,csv,jpg,jpeg,png,webp,doc,docx|max:10240',
        ]);

        $movementIds = collect($data['movement_ids']);

        if (!$this->userCanSeeAll()) {
            $cityId = $this->userCityId();

            if (!$cityId) {
                throw ValidationException::withMessages([
                    'movement_ids' => 'Tu usuario no tiene una regional asignada.',
                ]);
            }

            $movementIds = PrecintoMovement::query()
                ->whereIn('id', $movementIds)
                ->where('city_out_id', $cityId)
                ->pluck('id');

            if ($movementIds->isEmpty()) {
                throw ValidationException::withMessages([
                    'movement_ids' => 'Las salidas seleccionadas no pertenecen a tu regional.',
                ]);
            }
        }

        $filePath = $request->file('support_file')->store('precintos/soportes', 'public');

        $count = $movements->markSupportReceived(
            $movementIds->all(),
            $data['support_date'] ?? now()->toDateString(),
            auth()->id(),
            $filePath,
            $request->file('support_file')?->getClientOriginalName()
        );

        return back()->with('success', "Soporte registrado para {$count} movimiento(s).");
    }

    public function receiveRegional(Request $request, PrecintoMovementService $movements)
    {
        $user = $request->user();
        abort_unless(
            $this->userCanSeeAll() || $user?->can('precintos.salida_regional'),
            403
        );

        $data = $request->validate([
            'movement_ids' => ['required', 'array', 'min:1'],
            'movement_ids.*' => ['integer', 'exists:precinto_movements,id'],
            'received_date' => ['required', 'date', 'before_or_equal:today'],
        ]);

        $cityId = $this->userCanSeeAll() ? null : $this->userCityId();
        abort_unless($this->userCanSeeAll() || $cityId, 403, 'El usuario no tiene una regional asignada.');

        $count = $movements->markRegionalReceived(
            $data['movement_ids'],
            (int) $user->id,
            $data['received_date'],
            $cityId
        );

        if ($count < 1) {
            throw ValidationException::withMessages([
                'movement_ids' => 'No hay traslados pendientes de recibo para la regional del usuario.',
            ]);
        }

        return back()->with('success', "Se auditaron {$count} movimiento(s) como recibidos en la regional.");
    }

    /**
     * Compatibilidad temporal con el JavaScript anterior que guardaba el tema
     * contra /precintos/regionales en vez de /preferences.
     */
    public function legacyRegionalPut(Request $request, PrecintoMovementService $movements)
    {
        if ($request->has('theme_mode')) {
            return app(UserPreferenceController::class)->update($request);
        }

        return $this->receiveRegional($request, $movements);
    }

    public function regional(Request $request, PrecintoStockService $stock)
    {
        $user = $request->user();
        $canAccess = $this->userCanSeeAll()
            || $user?->can('precintos.ver')
            || $user?->can('precintos.salida_regional');

        abort_unless($canAccess, 403, 'No tienes permiso para consultar las regionales.');
        abort_unless(
            $this->userCanSeeAll() || $this->userCityId(),
            403,
            'El usuario regional no tiene una regional asignada.'
        );

        $filters = $this->filters($request);
        $this->scopeToUserCity($filters);
        $filters['regional_page'] = max(1, (int) $request->input('regional_page', 1));

        return view('precintos.regional', [
            'movements' => $stock->movements($filters, 10),
            'regionalTrace' => $stock->regionalTrace($filters, 10),
            'pendingRegionalReceipts' => $stock->pendingRegionalReceipts($filters),
            'supportMovements' => $stock->supportPendingMovements($filters),
            'metrics' => $stock->regionalMetrics($filters),
            'cities' => $this->cities(),
            'filters' => $filters,
            'userCityId' => $this->userCityId(),
            'canSeeAll' => $this->userCanSeeAll(),
            ...$this->exitOptions(),
        ]);
    }

    public function custodyExport(Request $request)
    {
        $cityId = $request->input('city_id');

        // Un usuario regional solo exporta el inventario de su propia regional.
        if (!$this->userCanSeeAll()) {
            $cityId = $this->userCityId() ?: -1;
        }

        $query = Precinto::query()
            ->with([
                'product:id,code,description',
                'purchaseGroup:id,purchase_id,type,code',
                'purchaseGroup.purchase:id,date,city_id',
                'purchaseGroup.purchase.city:city_id,city_name',
                'currentCity:city_id,city_name',
                'latestMovement',
                'latestMovement.customer:customer_id,name',
            ])
            ->when($cityId !== null && $cityId !== '', fn ($builder) => $builder->where(function ($sub) use ($cityId) {
                // Incluye el stock fisico de la regional y los precintos que ya
                // salieron desde esa regional (conservan city_out en su ultimo movimiento).
                $sub->where('current_city_id', $cityId)
                    ->orWhereHas('latestMovement', fn ($movement) => $movement->where('city_out_id', $cityId));
            }))
            ->when($request->input('product_id'), fn ($builder, $productId) => $builder->where('product_id', $productId))
            ->when($request->input('purchase_group_id'), fn ($builder, $groupId) => $builder->where('purchase_group_id', $groupId))
            ->when($request->input('status'), fn ($builder, $status) => $builder->where('status', $status))
            ->when($request->input('customer_id'), fn ($builder, $customerId) => $builder->whereHas(
                'latestMovement',
                fn ($movement) => $movement->where('customer_id', $customerId)
            ))
            ->when($request->boolean('only_available'), fn ($builder) => $builder->whereIn(
                'status',
                [Precinto::STATUS_AVAILABLE, Precinto::STATUS_IN_REGIONAL]
            ))
            ->orderBy('current_city_id')
            ->orderBy('purchase_group_id')
            ->orderBy('serial_normalized');

        $file = 'precintos_inventario_' . now()->format('Ymd_His') . '.csv';

        return response()->streamDownload(function () use ($query) {
            $output = fopen('php://output', 'w');
            fwrite($output, "\xEF\xBB\xBF");
            fputcsv($output, [
                'Serial', 'Codigo producto', 'Producto', 'Empaque', 'Tipo embalaje',
                'Compra', 'Regional actual', 'Zona', 'Estado',
                'Cliente ultimo movimiento', 'Placa ultimo movimiento',
                'Fecha ultimo movimiento', 'Soporte', 'Observaciones',
            ]);

            $query->chunk(500, function ($seals) use ($output) {
                foreach ($seals as $seal) {
                    $movement = $seal->latestMovement;
                    $support = '-';
                    if ($movement && in_array($movement->role, [PrecintoMovement::ROLE_CLIENT, PrecintoMovement::ROLE_PLATE], true)) {
                        $support = $movement->support_returned ? 'Documento devuelto' : 'Pendiente documento';
                    }

                    fputcsv($output, [
                        $seal->serial,
                        $seal->product?->code,
                        $seal->product?->description,
                        $seal->purchaseGroup?->code,
                        $seal->purchaseGroup?->type_label,
                        $seal->purchaseGroup?->purchase_id,
                        $seal->currentCity?->city_name ?? $seal->purchaseGroup?->purchase?->city?->city_name,
                        $seal->storage_zone,
                        $seal->status,
                        $movement?->customer?->name,
                        $movement?->vehicle_plate,
                        $movement?->date?->format('Y-m-d'),
                        $support,
                        $seal->notes,
                    ]);
                }
            });

            fclose($output);
        }, $file, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    private function filters(Request $request): array
    {
        return [
            'product_id' => $request->input('product_id'),
            'package_id' => $request->input('package_id'),
            'city_id' => $request->input('city_id'),
            'status' => $request->input('status'),
            'role' => $request->input('role'),
            'support' => $request->input('support'),
            'pending_regional' => $request->boolean('pending_regional'),
            'customer_id' => $request->input('customer_id'),
            'search' => trim((string) $request->input('search')),
            'from' => $request->input('from'),
            'to' => $request->input('to'),
        ];
    }

    private function scopeToUserCity(array &$filters): void
    {
        if ($this->userCanSeeAll()) {
            return;
        }

        $cityId = $this->userCityId();
        // Un usuario operativo sin regional no debe recibir datos de otra ciudad.
        $filters['city_id'] = $cityId ?: -1;
    }

    private function userCityId(): ?int
    {
        $user = auth()->user();
        if (!$user) {
            return null;
        }

        return app(PrecintoMovementService::class)->findCity($user->regional)?->city_id;
    }

    private function userCanSeeAll(): bool
    {
        $user = auth()->user();

        return $user && ($user->isSuperAdmin() || $user->can('precintos.administrar'));
    }

    private function products()
    {
        return PrecintoProduct::query()->where('is_active', true)->orderBy('code')->get();
    }

    private function packages($productId = null)
    {
        return PrecintoPackage::query()
            ->when($productId, fn ($query) => $query->where('product_id', $productId))
            ->orderBy('product_id')
            ->orderBy('name')
            ->get();
    }

    private function exitOptions(): array
    {
        $canSeeAll = $this->userCanSeeAll();
        $cityId = $this->userCityId();
        $availableStatuses = [
            \App\Models\Precinto::STATUS_AVAILABLE,
            \App\Models\Precinto::STATUS_IN_REGIONAL,
        ];

        $defaultCityId = $cityId ?: app(PrecintoMovementService::class)->mainCity()->city_id;
        // The exit modal must show physical stock in the selected origin,
        // never the historical quantity registered in the package.
        $availableCityId = $defaultCityId;
        $alreadyDelivered = fn ($query) => $query
            ->whereIn('role', [PrecintoMovement::ROLE_CLIENT, PrecintoMovement::ROLE_PLATE])
            ->whereNotNull('city_out_id');
        $cities = $this->cities();
        $cityNames = $cities->pluck('city_name', 'city_id');

        $groups = PrecintoPurchaseGroup::query()
            ->with(['purchase:id,product_id,city_id,status', 'purchase.city:city_id,city_name'])
            ->withCount(['seals as available_quantity' => function ($query) use ($availableStatuses, $availableCityId, $alreadyDelivered) {
                $query->whereIn('status', $availableStatuses);
                $query->where('current_city_id', $availableCityId)
                    ->where('storage_zone', Precinto::ZONE_REGIONAL)
                    ->whereDoesntHave('movements', $alreadyDelivered);
            }])
            ->withMin(['seals as current_city_id' => function ($query) use ($availableStatuses, $availableCityId, $alreadyDelivered) {
                $query->whereIn('status', $availableStatuses);
                $query->where('current_city_id', $availableCityId)
                    ->where('storage_zone', Precinto::ZONE_REGIONAL)
                    ->whereDoesntHave('movements', $alreadyDelivered);
            }], 'current_city_id')
            ->whereHas('purchase', fn ($query) => $query->where('status', 'CERRADA'))
            ->whereHas('seals', function ($query) use ($availableStatuses, $availableCityId, $alreadyDelivered) {
                $query->whereIn('status', $availableStatuses);
                $query->where('current_city_id', $availableCityId)
                    ->where('storage_zone', Precinto::ZONE_REGIONAL)
                    ->whereDoesntHave('movements', $alreadyDelivered);
            })
            ->orderBy('code')
            ->get();

        if (!$canSeeAll && !$cityId) {
            $groups = collect();
        }

        $groups->each(function (PrecintoPurchaseGroup $group) use ($cityNames) {
            $group->current_city_name = $cityNames[$group->current_city_id] ?? null;
        });

        return [
            'exitProducts' => $this->products(),
            'exitGroups' => $groups,
            'exitCities' => $cities,
            'exitCustomers' => Customer::query()->orderBy('name')->get(['customer_id', 'name']),
            'exitVehicles' => PrecintoVehicle::query()->orderBy('plate')->get(['id', 'plate', 'driver']),
            'exitRequesters' => PrecintoRequester::query()->orderBy('name')->get(['id', 'name']),
            'exitOriginCityId' => $this->userCityId(),
            'exitDefaultCityId' => $defaultCityId,
            'exitCanSeeAll' => $canSeeAll,
        ];
    }

    private function cities()
    {
        return City::query()->orderBy('city_name')->get(['city_id', 'city_name', 'city_store']);
    }
}
