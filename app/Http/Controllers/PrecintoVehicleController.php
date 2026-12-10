<?php

namespace App\Http\Controllers;

use App\Models\City;
use App\Models\Customer;
use App\Models\PrecintoVehicle;
use App\Services\Precintos\PrecintoNormalizer;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use App\Services\Precintos\PrecintoVehicleImportService;

class PrecintoVehicleController extends Controller
{
    public function index(Request $request)
    {
        $search = trim((string) $request->input('search', ''));
        $vehicles = PrecintoVehicle::query()
            ->with(['customer:customer_id,name', 'city:city_id,city_name'])
            ->when($search !== '', function ($query) use ($search) {
                $like = '%' . $search . '%';
                $query->where(function ($subQuery) use ($like) {
                    $subQuery->where('plate', 'like', $like)
                        ->orWhere('driver', 'like', $like)
                        ->orWhere('document_number', 'like', $like)
                        ->orWhere('phone', 'like', $like)
                        ->orWhereHas('customer', fn ($customer) => $customer->where('name', 'like', $like))
                        ->orWhereHas('city', fn ($city) => $city->where('city_name', 'like', $like));
                });
            })
            ->orderBy('plate')
            ->paginate(20)
            ->withQueryString();

        return view('precintos.vehicles', [
            'vehicles' => $vehicles,
            'customers' => Customer::query()->orderBy('name')->get(['customer_id', 'name']),
            'cities' => City::query()->orderBy('city_name')->get(['city_id', 'city_name']),
            'search' => $search,
        ]);
    }

    public function store(Request $request)
    {
        $data = $this->validated($request);
        // Todo vehiculo nuevo queda activo por defecto.
        $data['status'] = $data['status'] ?: 'ACTIVO';
        PrecintoVehicle::create($data);

        return back()->with('success', 'Vehiculo registrado correctamente.');
    }

    public function update(Request $request, PrecintoVehicle $vehicle)
    {
        $data = $this->validated($request, $vehicle);
        $vehicle->update($data);

        return back()->with('success', 'Vehiculo actualizado correctamente.');
    }

    public function destroy(PrecintoVehicle $vehicle)
    {
        if ($vehicle->movements()->exists()) {
            return back()->with('error', 'No se puede eliminar la placa porque tiene movimientos asociados. Cambie su estado a inactivo.');
        }

        $vehicle->delete();

        return back()->with('success', 'Vehiculo eliminado correctamente.');
    }

    public function import(Request $request, PrecintoVehicleImportService $importer)
    {
        $request->validate([
            'file' => 'required|file|mimes:xlsx,xls,csv,txt|max:20480',
            'dry_run' => 'nullable|boolean',
        ]);

        try {
            $report = $importer->import(
                $request->file('file')->getRealPath(),
                $request->boolean('dry_run')
            );

            $message = $request->boolean('dry_run')
                ? "Simulación correcta: {$report['total']} filas válidas."
                : "Importación correcta: {$report['created']} creados y {$report['updated']} actualizados.";

            if (!empty($report['skipped'])) {
                $message .= " {$report['skipped']} placas repetidas fueron omitidas.";
            }

            return back()->with('success', $message)->with('vehicle_import_report', $report);
        } catch (\Throwable $exception) {
            return back()->withErrors(['vehicle_import' => 'No se pudo importar el archivo: ' . $exception->getMessage()]);
        }
    }

    public function template()
    {
        $spreadsheet = new Spreadsheet();
        $sheet = $spreadsheet->getActiveSheet();
        $sheet->setTitle('Vehiculos');
        $sheet->fromArray([
            ['PLACA', 'CONDUCTOR', 'DOCUMENTO', 'TELEFONO', 'TIPOLOGIA', 'ESTADO', 'CLIENTE', 'REGIONAL'],
            ['ABC123', 'Nombre conductor', '123456789', '3000000000', 'Camioneta', 'ACTIVO', 'Nombre exacto del cliente', 'BOGOTA'],
        ], null, 'A1');
        $sheet->getStyle('A1:H1')->getFont()->setBold(true);
        foreach (range('A', 'H') as $column) {
            $sheet->getColumnDimension($column)->setAutoSize(true);
        }

        $tempPath = storage_path('app/temp/plantilla_vehiculos_' . now()->format('YmdHis') . '.xlsx');
        if (!is_dir(dirname($tempPath))) {
            mkdir(dirname($tempPath), 0775, true);
        }

        (new Xlsx($spreadsheet))->save($tempPath);
        $spreadsheet->disconnectWorksheets();
        unset($spreadsheet);

        return response()->download($tempPath, 'plantilla_vehiculos_precintos.xlsx')->deleteFileAfterSend(true);
    }

    private function validated(Request $request, ?PrecintoVehicle $vehicle = null): array
    {
        $request->merge([
            'plate' => PrecintoNormalizer::plate($request->input('plate', '')),
        ]);

        $data = $request->validate([
            'plate' => [
                'required',
                'string',
                'max:20',
                'regex:/^[A-Z]{3}\d{3}$/',
                Rule::unique('precinto_vehicles', 'plate')->ignore($vehicle?->id),
            ],
            'driver' => ['nullable', 'string', 'max:150'],
            'document_number' => ['nullable', 'string', 'max:30'],
            'phone' => ['nullable', 'string', 'max:30'],
            'typology' => ['nullable', 'string', 'max:100'],
            'status' => ['nullable', 'string', 'max:30'],
            'customer_id' => ['nullable', 'integer', 'exists:customers,customer_id'],
            'city_id' => ['nullable', 'integer', 'exists:cities,city_id'],
        ]);

        return $data;
    }
}
