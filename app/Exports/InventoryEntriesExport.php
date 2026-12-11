<?php

namespace App\Exports;

use App\Models\Inventory;
use Carbon\Carbon;
use Maatwebsite\Excel\Concerns\FromCollection;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithColumnWidths;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithMapping;
use Maatwebsite\Excel\Concerns\WithStyles;
use Maatwebsite\Excel\Concerns\WithTitle;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

class InventoryEntriesExport implements
    FromCollection,
    WithHeadings,
    WithMapping,
    WithStyles,
    WithColumnWidths,
    WithTitle,
    ShouldAutoSize
{
    protected $startDate, $endDate, $product, $warehouse, $location, $customer;

    protected $rows;

    public function __construct($startDate = null, $endDate = null, $product = null, $warehouse = null, $location = null, $customer = null)
    {
        $this->startDate = $startDate;
        $this->endDate = $endDate;
        $this->product = $product;
        $this->warehouse = $warehouse;
        $this->location = $location;
        $this->customer = $customer;
    }

    /**
     * Historial de ingresos: una fila por cada registro de ingreso (status INGRESO),
     * tal como se muestra en /inventory-details. No calcula stock ni salidas.
     */
    public function collection()
    {
        if ($this->rows !== null) {
            return $this->rows;
        }

        return $this->rows = Inventory::query()
            ->where('status', 'INGRESO')
            ->when($this->customer, fn ($query) => $query->where('customer', $this->customer))
            ->when($this->warehouse, fn ($query) => $query->where('warehouse', $this->warehouse))
            ->when($this->product, fn ($query) => $query->where('item_description', $this->product))
            ->when($this->location, function ($query) {
                $query->where(function ($subQuery) {
                    $subQuery->where('localizacion', $this->location)
                        ->orWhereHas('itemLocations.location', function ($locationQuery) {
                            $locationQuery->where('name', $this->location);
                        });
                });
            })
            ->when($this->startDate, fn ($query) => $query->whereDate('entry_date', '>=', $this->startDate))
            ->when($this->endDate, fn ($query) => $query->whereDate('entry_date', '<=', $this->endDate))
            ->orderByDesc('entry_date')
            ->orderByDesc('id')
            ->get();
    }

    public function headings(): array
    {
        return [
            'Cliente',
            'SKU',
            'Estado',
            'Lote',
            'Fecha de Expiración',
            'Condición del Artículo',
            'Fecha de Ingreso',
            'Almacén',
            'Localización',
            'Comercio',
            'Descripción del Artículo',
            'Cantidad',
            'Valor',
            'Tipo',
            'Observaciones',
            'Documento Ingreso',
            'Documento',
        ];
    }

    public function map($inventory): array
    {
        return [
            $inventory->customer ?? 'N/A',
            $inventory->sku ?? 'N/A',
            $inventory->status ?? 'N/A',
            $inventory->batch ?? 'N/A',
            $this->formatDate($inventory->expiry_date),
            $inventory->item_condition ?? 'N/A',
            $this->formatDate($inventory->entry_date),
            $inventory->warehouse ?? 'N/A',
            $inventory->localizacion ?? 'N/A',
            $inventory->commerce ?? 'N/A',
            $inventory->item_description ?? 'N/A',
            (int) $inventory->quantity,
            (float) $inventory->value,
            $inventory->type ?? 'N/A',
            $inventory->observations ?? 'N/A',
            $inventory->entry_document ?? 'N/A',
            $inventory->document_path ? asset($inventory->document_path) : 'N/A',
        ];
    }

    public function styles(Worksheet $sheet)
    {
        $rowCount = $this->collection()->count() + 1;

        return [
            1 => [
                'font' => [
                    'bold' => true,
                    'color' => ['rgb' => 'FFFFFF'],
                    'size' => 12,
                ],
                'fill' => [
                    'fillType' => Fill::FILL_SOLID,
                    'startColor' => ['rgb' => 'DC3545'],
                ],
                'alignment' => [
                    'horizontal' => Alignment::HORIZONTAL_CENTER,
                    'vertical' => Alignment::VERTICAL_CENTER,
                ],
                'borders' => [
                    'allBorders' => [
                        'borderStyle' => Border::BORDER_THIN,
                        'color' => ['rgb' => '000000'],
                    ],
                ],
            ],
            "A2:Q{$rowCount}" => [
                'borders' => [
                    'allBorders' => [
                        'borderStyle' => Border::BORDER_THIN,
                        'color' => ['rgb' => 'CCCCCC'],
                    ],
                ],
                'alignment' => [
                    'vertical' => Alignment::VERTICAL_CENTER,
                ],
            ],
            "E2:E{$rowCount}" => [
                'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER],
            ],
            "G2:G{$rowCount}" => [
                'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER],
            ],
            "L2:L{$rowCount}" => [
                'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER],
                'numberFormat' => ['formatCode' => '#,##0'],
            ],
            "M2:M{$rowCount}" => [
                'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER],
                'numberFormat' => ['formatCode' => '#,##0.00'],
            ],
            "P2:Q{$rowCount}" => [
                'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER],
            ],
        ];
    }

    public function columnWidths(): array
    {
        return [
            'A' => 25, // Cliente
            'B' => 15, // SKU
            'C' => 12, // Estado
            'D' => 15, // Lote
            'E' => 18, // Fecha de Expiración
            'F' => 22, // Condición del Artículo
            'G' => 18, // Fecha de Ingreso
            'H' => 20, // Almacén
            'I' => 18, // Localización
            'J' => 20, // Comercio
            'K' => 40, // Descripción del Artículo
            'L' => 12, // Cantidad
            'M' => 15, // Valor
            'N' => 15, // Tipo
            'O' => 35, // Observaciones
            'P' => 20, // Documento Ingreso
            'Q' => 45, // Documento
        ];
    }

    public function title(): string
    {
        return 'Historial de Ingresos';
    }

    private function formatDate($date): string
    {
        if (empty($date)) {
            return 'N/A';
        }

        try {
            return Carbon::parse($date)->format('d/m/Y');
        } catch (\Throwable $exception) {
            return 'N/A';
        }
    }
}
