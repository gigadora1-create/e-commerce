<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use App\Models\User;

class PrecintoMovement extends Model
{
    use HasFactory;

    public const ROLE_CLIENT = 'CLIENTE';
    public const ROLE_PLATE = 'PLACA';
    public const ROLE_REGIONAL = 'REGIONAL';

    protected $table = 'precinto_movements';

    protected $fillable = [
        'date',
        'precinto_id',
        'requester_id',
        'requester_name',
        'authorized_by',
        'origin_city_id',
        'destination_city_id',
        'role',
        'customer_id',
        'vehicle_plate',
        'city_out_id',
        'delivered_at',
        'regional_received_at',
        'regional_received_by',
        'route_origin',
        'route_destination',
        'support_returned',
        'support_received_at',
        'support_file_path',
        'support_file_name',
        'acta_file_path',
        'acta_file_name',
        'acta_pdf_file_path',
        'acta_pdf_file_name',
        'notes',
        'source_notes',
        'source_hash',
        'data_issues',
        'created_by',
    ];

    protected $casts = [
        'date' => 'date',
        'delivered_at' => 'date',
        'regional_received_at' => 'date',
        'support_returned' => 'boolean',
        'support_received_at' => 'date',
        'data_issues' => 'array',
    ];

    protected $appends = ['state', 'alert', 'observation', 'role_label'];

    public function precinto(): BelongsTo
    {
        return $this->belongsTo(Precinto::class, 'precinto_id');
    }

    public function requester(): BelongsTo
    {
        return $this->belongsTo(PrecintoRequester::class, 'requester_id');
    }

    public function originCity(): BelongsTo
    {
        return $this->belongsTo(City::class, 'origin_city_id', 'city_id');
    }

    public function destinationCity(): BelongsTo
    {
        return $this->belongsTo(City::class, 'destination_city_id', 'city_id');
    }

    public function cityOut(): BelongsTo
    {
        return $this->belongsTo(City::class, 'city_out_id', 'city_id');
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class, 'customer_id', 'customer_id');
    }

    public function vehicle(): BelongsTo
    {
        return $this->belongsTo(PrecintoVehicle::class, 'vehicle_plate', 'plate');
    }

    public function regionalReceivedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'regional_received_by');
    }

    public function getStateAttribute(): string
    {
        return $this->support_returned ? 'EFECTUADO' : 'BLOQUEO';
    }

    public function getAlertAttribute(): string
    {
        return $this->support_returned ? 'ENTREGADO A RUTA' : 'LLAMAR FUNCIONARIO';
    }

    public function getObservationAttribute(): string
    {
        return $this->support_returned ? 'SOPORTE DOCUMENTO DEVUELTO' : 'REVISAR FALTANTES';
    }

    public function getRoleLabelAttribute(): string
    {
        return match ($this->role) {
            self::ROLE_PLATE => 'Placa',
            self::ROLE_REGIONAL => 'Regional',
            default => 'Cliente',
        };
    }

    public function getPendingRegionalAttribute(): bool
    {
        return $this->role === self::ROLE_REGIONAL && $this->city_out_id === null;
    }

    public function scopePendingSupport($query)
    {
        return $query->where('support_returned', false);
    }

    public function scopePendingRegional($query)
    {
        return $query->where('role', self::ROLE_REGIONAL)->whereNull('city_out_id');
    }

    public function scopeForCity($query, int $cityId)
    {
        return $query->where(function ($sub) use ($cityId) {
            $sub->where('origin_city_id', $cityId)
                ->orWhere('destination_city_id', $cityId)
                ->orWhere('city_out_id', $cityId);
        });
    }

    public function scopeBetweenDates($query, ?string $from, ?string $to)
    {
        return $query
            ->when($from, fn ($q) => $q->whereDate('date', '>=', $from))
            ->when($to, fn ($q) => $q->whereDate('date', '<=', $to));
    }

    public function scopeSearch($query, ?string $term)
    {
        if (!$term) {
            return $query;
        }

        $like = '%' . trim($term) . '%';

        return $query->where(function ($sub) use ($like) {
            $sub->where('requester_name', 'like', $like)
                ->orWhere('authorized_by', 'like', $like)
                ->orWhere('vehicle_plate', 'like', $like)
                ->orWhereHas('precinto', fn ($seal) => $seal->where('serial', 'like', $like))
                ->orWhereHas('precinto.purchaseGroup', fn ($group) => $group->where('code', 'like', $like))
                ->orWhereHas('customer', fn ($customer) => $customer->where('name', 'like', $like));
        });
    }
}
