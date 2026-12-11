<?php

namespace App\Services\Precintos;

use App\Models\Precinto;
use App\Models\PrecintoDamageReport;
use App\Models\PrecintoMovement;
use Illuminate\Support\Facades\DB;

class PrecintoDamageService
{
    public function report(
        string $input,
        string $reason,
        ?string $notes,
        ?int $userId,
        string $type = PrecintoDamageReport::TYPE_DAMAGED,
        ?string $documentPath = null,
        ?string $documentName = null
    ): int {
        $type = strtoupper(trim($type)) === PrecintoDamageReport::TYPE_LOST
            ? PrecintoDamageReport::TYPE_LOST
            : PrecintoDamageReport::TYPE_DAMAGED;

        $serials = collect(preg_split('/[,;\r\n]+/u', trim($input), -1, PREG_SPLIT_NO_EMPTY))
            ->map(fn ($serial) => trim($serial))
            ->filter()
            ->unique()
            ->values();

        $candidates = Precinto::query()
            ->whereIn('serial', $serials->all())
            ->get();

        // Resolve the printed serial before checking its history. A normalized
        // value can be shared by legacy imports, so a similar serial must not
        // block the requested one.
        $seals = $serials->map(function (string $serial) use ($candidates) {
            return $candidates->first(fn (Precinto $seal) => strcasecmp(trim($seal->serial), trim($serial)) === 0);
        })->filter()->unique('id')->values();

        $missing = $serials->filter(fn ($serial) => !$seals->contains(fn (Precinto $seal) => strcasecmp(trim($seal->serial), trim($serial)) === 0))->values();
        if ($missing->isNotEmpty()) {
            throw new \InvalidArgumentException('No se encontraron: ' . $missing->take(20)->implode(', '));
        }

        $alreadyDelivered = PrecintoMovement::query()
            ->whereIn('precinto_id', $seals->pluck('id'))
            ->whereIn('role', [PrecintoMovement::ROLE_CLIENT, PrecintoMovement::ROLE_PLATE])
            ->where('support_returned', true)
            ->with('precinto:id,serial')
            ->get()
            ->pluck('precinto.serial')
            ->filter()
            ->unique();
        if ($alreadyDelivered->isNotEmpty()) {
            throw new \InvalidArgumentException('No se pueden dar de baja porque tienen una Salida completa: ' . $alreadyDelivered->implode(', '));
        }

        return DB::transaction(function () use ($seals, $reason, $notes, $userId, $type, $documentPath, $documentName) {
            $count = 0;
            $newStatus = $type === PrecintoDamageReport::TYPE_LOST
                ? Precinto::STATUS_LOST
                : Precinto::STATUS_DAMAGED;
            $label = $type === PrecintoDamageReport::TYPE_LOST
                ? 'Baja por pérdida/hurto: '
                : 'Baja por daño: ';

            foreach ($seals as $seal) {
                if (in_array($seal->status, [Precinto::STATUS_DAMAGED, Precinto::STATUS_LOST], true)) {
                    continue;
                }

                PrecintoDamageReport::create([
                    'precinto_id' => $seal->id,
                    'serial' => $seal->serial,
                    'type' => $type,
                    'reason' => $reason,
                    'notes' => $notes,
                    'document_path' => $documentPath,
                    'document_name' => $documentName,
                    'reported_by' => $userId,
                    'reported_at' => now(),
                ]);

                $seal->update([
                    'status' => $newStatus,
                    'storage_zone' => null,
                    'notes' => trim(implode(' | ', array_filter([
                        $seal->notes,
                        $label . $reason,
                        $notes,
                    ]))),
                ]);
                $count++;
            }

            return $count;
        });
    }
}
