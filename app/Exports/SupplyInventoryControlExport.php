<?php

namespace App\Exports;

use Illuminate\Support\Collection;
use Maatwebsite\Excel\Concerns\WithMultipleSheets;

class SupplyInventoryControlExport implements WithMultipleSheets
{
    public function __construct(private readonly array $control) {}

    public function sheets(): array
    {
        return [
            new SupplyInventoryStockSheet($this->control['products']),
            new SupplyInventoryClientSheet($this->control['clients']),
            new SupplyInventoryUserSheet($this->control['users']),
            new SupplyInventoryMovementSheet($this->control['movements']),
        ];
    }
}

abstract class SupplyInventorySheet
{
    public function __construct(protected readonly Collection $rows) {}

    public function collection(): Collection
    {
        return $this->rows;
    }
}

class SupplyInventoryStockSheet extends SupplyInventorySheet implements
    \Maatwebsite\Excel\Concerns\FromCollection,
    \Maatwebsite\Excel\Concerns\WithHeadings,
    \Maatwebsite\Excel\Concerns\WithTitle,
    \Maatwebsite\Excel\Concerns\ShouldAutoSize
{
    public function collection(): Collection
    {
        return $this->rows->map(fn (array $row) => [
            $row['catalog_number'], $row['name'], $row['entries'], $row['exits'],
            $row['stock_on_hand'], $row['reserved_stock'], $row['available_stock'],
        ]);
    }

    public function headings(): array
    {
        return ['Producto', 'Nombre', 'Ingresos periodo', 'Salidas periodo', 'Stock fisico', 'Reservado', 'Stock disponible'];
    }

    public function title(): string
    {
        return 'Stock por producto';
    }
}

class SupplyInventoryClientSheet extends SupplyInventorySheet implements
    \Maatwebsite\Excel\Concerns\FromCollection,
    \Maatwebsite\Excel\Concerns\WithHeadings,
    \Maatwebsite\Excel\Concerns\WithTitle,
    \Maatwebsite\Excel\Concerns\ShouldAutoSize
{
    public function collection(): Collection
    {
        return $this->rows->map(fn (array $row) => [$row['client_name'], $row['exits'], $row['movements']]);
    }

    public function headings(): array
    {
        return ['Cliente', 'Unidades salidas', 'Movimientos'];
    }

    public function title(): string
    {
        return 'Salidas por cliente';
    }
}

class SupplyInventoryUserSheet extends SupplyInventorySheet implements
    \Maatwebsite\Excel\Concerns\FromCollection,
    \Maatwebsite\Excel\Concerns\WithHeadings,
    \Maatwebsite\Excel\Concerns\WithTitle,
    \Maatwebsite\Excel\Concerns\ShouldAutoSize
{
    public function collection(): Collection
    {
        return $this->rows->map(fn (array $row) => [$row['user_name'], $row['exits'], $row['movements']]);
    }

    public function headings(): array
    {
        return ['Usuario responsable', 'Unidades salidas', 'Movimientos'];
    }

    public function title(): string
    {
        return 'Salidas por usuario';
    }
}

class SupplyInventoryMovementSheet extends SupplyInventorySheet implements
    \Maatwebsite\Excel\Concerns\FromCollection,
    \Maatwebsite\Excel\Concerns\WithHeadings,
    \Maatwebsite\Excel\Concerns\WithTitle,
    \Maatwebsite\Excel\Concerns\ShouldAutoSize
{
    public function collection(): Collection
    {
        return $this->rows->map(fn (array $row) => [
            $row['movement_at'], $row['movement_type_label'], $row['catalog_number'],
            $row['product_name'], $row['client_name'], $row['quantity'],
            $row['stock_on_hand_after'], $row['user_name'],
        ]);
    }

    public function headings(): array
    {
        return ['Fecha', 'Movimiento', 'Producto', 'Nombre producto', 'Cliente', 'Cantidad', 'Stock posterior', 'Usuario'];
    }

    public function title(): string
    {
        return 'Movimientos';
    }
}
