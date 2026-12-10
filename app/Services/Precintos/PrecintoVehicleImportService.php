<?php

namespace App\Services\Precintos;

use App\Models\City;
use App\Models\Customer;
use App\Models\PrecintoVehicle;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Spreadsheet;

class PrecintoVehicleImportService
{
    private const HEADERS = [
        'placa' => 'plate',
        'plate' => 'plate',
        'conductor' => 'driver',
        'driver' => 'driver',
        'documento' => 'document_number',
        'document_number' => 'document_number',
        'telefono' => 'phone',
        'phone' => 'phone',
        'tipologia' => 'typology',
        'typology' => 'typology',
        'estado' => 'status',
        'status' => 'status',
        'cliente' => 'customer_id',
        'customer' => 'customer_id',
        'customer_id' => 'customer_id',
        'regional' => 'city_id',
        'ciudad' => 'city_id',
        'city' => 'city_id',
        'city_id' => 'city_id',
    ];

    public function import(string $path, bool $dryRun = false): array
    {
        $rows = $this->readRows($path);
        $errors = [];
        $prepared = [];
        $seen = [];
        $skipped = 0;

        foreach ($rows as $rowNumber => $row) {
            if ($this->isEmpty($row)) {
                continue;
            }

            $plate = PrecintoNormalizer::plate($row['plate'] ?? '');
            if (!PrecintoNormalizer::isPlate($plate)) {
                $errors[] = "Fila {$rowNumber}: la placa debe tener formato ABC123.";
                continue;
            }

            // Una placa repetida en el archivo no bloquea la importacion: se
            // procesa la primera aparicion y se omite el resto.
            if (isset($seen[$plate])) {
                $skipped++;
                continue;
            }
            $seen[$plate] = true;

            $prepared[] = [
                'plate' => $plate,
                'driver' => $this->text($row['driver'] ?? null, 150),
                'document_number' => $this->text($row['document_number'] ?? null, 30),
                'phone' => $this->text($row['phone'] ?? null, 30),
                'typology' => $this->text($row['typology'] ?? null, 100),
                // Sin estado en el archivo el vehiculo nuevo se registra ACTIVO.
                'status' => $this->normalizeStatus($row['status'] ?? null),
                // Cliente y regional son opcionales. Si vienen y no coinciden
                // simplemente se guardan vacios en lugar de bloquear el archivo.
                'customer_id' => $this->resolveCustomer($row['customer_id'] ?? null),
                'city_id' => $this->resolveCity($row['city_id'] ?? null),
            ];
        }

        if ($errors !== []) {
            throw new \InvalidArgumentException(implode(' ', array_slice($errors, 0, 20)));
        }

        $existing = PrecintoVehicle::query()
            ->whereIn('plate', collect($prepared)->pluck('plate'))
            ->get()
            ->keyBy('plate');

        $created = 0;
        $updated = 0;
        if (!$dryRun) {
            DB::transaction(function () use ($prepared, $existing, &$created, &$updated) {
                foreach ($prepared as $data) {
                    $vehicle = $existing->get($data['plate']);

                    if ($vehicle) {
                        $payload = $data;
                        // Actualizacion: si el archivo no trae estado se conserva el actual.
                        if ($payload['status'] === null) {
                            unset($payload['status']);
                        }
                        $vehicle->update($payload);
                        $updated++;
                        continue;
                    }

                    // Ingreso nuevo: siempre activo.
                    $data['status'] = 'ACTIVO';
                    PrecintoVehicle::create($data);
                    $created++;
                }
            });
        } else {
            $created = count($prepared) - $existing->count();
            $updated = $existing->count();
        }

        return [
            'total' => count($prepared),
            'created' => $created,
            'updated' => $updated,
            'skipped' => $skipped,
            'dry_run' => $dryRun,
        ];
    }

    private function readRows(string $path): Collection
    {
        $spreadsheet = $this->loadSpreadsheet($path);
        $sheet = $spreadsheet->getActiveSheet();
        $rawRows = $sheet->toArray(null, true, true, true);
        $headerRow = null;
        $headers = [];

        foreach ($rawRows as $rowNumber => $row) {
            $candidate = [];
            foreach ($row as $column => $value) {
                $key = $this->headerKey($value);
                if (isset(self::HEADERS[$key])) {
                    $candidate[$column] = self::HEADERS[$key];
                }
            }
            if (in_array('plate', $candidate, true)) {
                $headerRow = $rowNumber;
                $headers = $candidate;
                break;
            }
        }

        if ($headerRow === null) {
            throw new \InvalidArgumentException('El archivo debe contener una columna Placa.');
        }

        $rows = collect();
        foreach ($rawRows as $rowNumber => $row) {
            if ($rowNumber <= $headerRow) {
                continue;
            }

            $mapped = [];
            foreach ($headers as $column => $field) {
                $mapped[$field] = $row[$column] ?? null;
            }
            $rows->put($rowNumber, $mapped);
        }

        return $rows;
    }

    /**
     * Carga XLSX/XLS por contenido real del archivo y CSV/TXT como texto plano.
     * Se usa el contenido y no la extension porque el archivo temporal subido
     * por el navegador no conserva la extension original.
     */
    private function loadSpreadsheet(string $path): Spreadsheet
    {
        $signature = (string) file_get_contents($path, false, null, 0, 4);

        if (str_starts_with($signature, "PK\x03\x04") || str_starts_with($signature, "\xD0\xCF\x11\xE0")) {
            return IOFactory::load($path);
        }

        $reader = IOFactory::createReader('Csv');
        $reader->setDelimiter($this->detectDelimiter($path));
        $reader->setSheetIndex(0);

        return $reader->load($path);
    }

    private function detectDelimiter(string $path): string
    {
        $handle = @fopen($path, 'r');
        $firstLine = $handle ? (string) fgets($handle) : '';
        if ($handle) {
            fclose($handle);
        }

        $candidates = [
            ',' => substr_count($firstLine, ','),
            ';' => substr_count($firstLine, ';'),
            "\t" => substr_count($firstLine, "\t"),
            '|' => substr_count($firstLine, '|'),
        ];
        arsort($candidates);
        $delimiter = array_key_first($candidates);

        return $candidates[$delimiter] > 0 ? (string) $delimiter : ',';
    }

    private function normalizeStatus($value): ?string
    {
        $value = mb_strtolower(trim((string) $value));
        if ($value === '') {
            return null;
        }

        $inactive = ['inactivo', 'inactiva', 'inactive', '0', 'no', 'bloqueado', 'bloqueada', 'deshabilitado', 'deshabilitada', 'retirado', 'retirada'];

        return in_array($value, $inactive, true) ? 'INACTIVO' : 'ACTIVO';
    }

    private function resolveCustomer($value): ?int
    {
        $value = trim((string) $value);
        if ($value === '') {
            return null;
        }

        $customer = ctype_digit($value)
            ? Customer::find((int) $value)
            : Customer::query()->whereRaw('UPPER(name) = ?', [mb_strtoupper($value)])->first();

        return $customer ? (int) $customer->customer_id : null;
    }

    private function resolveCity($value): ?int
    {
        $value = trim((string) $value);
        if ($value === '') {
            return null;
        }

        $city = ctype_digit($value)
            ? City::find((int) $value)
            : City::query()->whereRaw('UPPER(city_name) = ?', [mb_strtoupper($value)])->first();

        return $city ? (int) $city->city_id : null;
    }

    private function headerKey($value): string
    {
        $value = str_replace("\xEF\xBB\xBF", '', (string) $value);
        $value = strtr(mb_strtolower(trim($value)), [
            'á' => 'a', 'é' => 'e', 'í' => 'i', 'ó' => 'o', 'ú' => 'u',
            'ü' => 'u', 'ñ' => 'n',
        ]);

        return str_replace([' ', '-', '.', '/'], '_', $value);
    }

    private function text($value, int $max): ?string
    {
        $value = trim((string) $value);
        return $value === '' ? null : mb_substr($value, 0, $max);
    }

    private function isEmpty(array $row): bool
    {
        return collect($row)->filter(fn ($value) => trim((string) $value) !== '')->isEmpty();
    }
}
