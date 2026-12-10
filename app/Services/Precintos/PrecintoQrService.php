<?php

namespace App\Services\Precintos;

use App\Models\Precinto;
use App\Models\PrecintoPurchaseGroup;
use Endroid\QrCode\Builder\Builder;
use Endroid\QrCode\Encoding\Encoding;
use Endroid\QrCode\ErrorCorrectionLevel;
use Endroid\QrCode\Writer\PngWriter;
use Illuminate\Support\Collection;

class PrecintoQrService
{
    /**
     * Builds printable QR labels from selected physical packages.
     * The QR payload remains the unique seal serial for scanner compatibility.
     */
    public function labels(array $groupIds): Collection
    {
        $groups = PrecintoPurchaseGroup::query()
            ->with([
                'purchase:id,product_id,city_id,date',
                'purchase.product:id,code,description',
                'purchase.city:city_id,city_name',
                'seals:id,purchase_group_id,serial,serial_normalized',
            ])
            ->whereIn('id', array_values(array_unique(array_map('intval', $groupIds))))
            ->orderBy('id')
            ->get();

        return $groups->flatMap(function (PrecintoPurchaseGroup $group) {
            return $group->seals->sortBy('serial_normalized')->map(function ($seal) use ($group) {
                return [
                    'serial' => $seal->serial,
                    'data_uri' => $this->qrDataUri((string) $seal->serial),
                    'package' => $group->code,
                    'package_type' => $group->type_label,
                    'product' => $group->purchase?->product?->description ?: $group->purchase?->product?->code ?: 'Precinto',
                    'product_code' => $group->purchase?->product?->code,
                    'city' => $group->purchase?->city?->city_name,
                    'date' => $group->purchase?->date?->format('d/m/Y'),
                ];
            });
        })->values();
    }

    /**
     * Builds labels from free text. One value per line, comma or semicolon is
     * supported so an operator can print a new box code before it is persisted.
     * Existing serials receive their purchase/package metadata when available.
     */
    public function labelsFromText(string $input): array
    {
        // No se eliminan duplicados: cada linea del formulario produce una
        // etiqueta. Asi se pueden imprimir varias copias del mismo empaque.
        $serials = collect(preg_split('/[,;\r\n]+/u', trim($input), -1, PREG_SPLIT_NO_EMPTY))
            ->map(fn ($serial) => trim($serial))
            ->filter()
            ->values();

        $normalized = $serials->map(fn ($serial) => PrecintoNormalizer::serial($serial))->filter()->values();
        $seals = Precinto::query()
            ->with([
                'purchaseGroup.purchase.product:id,code,description',
                'purchaseGroup.purchase.city:city_id,city_name',
            ])
            ->where(function ($query) use ($serials, $normalized) {
                $query->whereIn('serial', $serials->all())
                    ->orWhereIn('serial_normalized', $normalized->all());
            })
            ->get();

        $byExactSerial = $seals->keyBy('serial');
        $byNormalizedSerial = $seals->groupBy(fn (Precinto $seal) => PrecintoNormalizer::serial($seal->serial));

        $labels = $serials->map(function (string $value) use ($byExactSerial, $byNormalizedSerial) {
            $seal = $byExactSerial->get($value) ?: $byNormalizedSerial->get(PrecintoNormalizer::serial($value))?->first();
            $group = $seal?->purchaseGroup;

            return [
                'serial' => $value,
                'data_uri' => $this->qrDataUri($value),
                'package' => $group?->code ?: 'MANUAL',
                'package_type' => $group?->type_label ?: 'Texto manual',
                'product' => $group?->purchase?->product?->description ?: $group?->purchase?->product?->code ?: 'Marcación de empaque',
                'product_code' => $group?->purchase?->product?->code,
                'city' => $group?->purchase?->city?->city_name,
                'date' => $group?->purchase?->date?->format('d/m/Y') ?: now()->format('d/m/Y'),
            ];
        })->values();

        return ['labels' => $labels, 'missing' => []];
    }

    private function qrDataUri(string $serial): string
    {
        return Builder::create()
            ->writer(new PngWriter())
            ->data($serial)
            ->encoding(new Encoding('UTF-8'))
            ->errorCorrectionLevel(ErrorCorrectionLevel::High)
            ->size(260)
            ->margin(12)
            ->build()
            ->getDataUri();
    }
}
