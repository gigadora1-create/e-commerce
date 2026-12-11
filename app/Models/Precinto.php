<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Precinto extends Model
{
    use HasFactory;

    public const STATUS_AVAILABLE = 'DISPONIBLE';
    public const STATUS_IN_REGIONAL = 'EN_REGIONAL';
    public const STATUS_DISPATCHED = 'DESPACHADO';
    public const STATUS_DAMAGED = 'DANADO';
    public const STATUS_LOST = 'PERDIDO';
    public const ZONE_BLOCKS = 'BLOQUEOS';
    public const ZONE_REGIONAL = 'REGIONAL';

    protected $table = 'precintos';

    protected $fillable = [
        'product_id',
        'package_id',
        'purchase_group_id',
        'serial',
        'serial_normalized',
        'status',
        'current_city_id',
        'storage_zone',
        'no_custody',
        'notes',
    ];

    protected $casts = [
        'no_custody' => 'boolean',
    ];

    public function product(): BelongsTo
    {
        return $this->belongsTo(PrecintoProduct::class, 'product_id');
    }

    public function package(): BelongsTo
    {
        return $this->belongsTo(PrecintoPackage::class, 'package_id');
    }

    public function purchaseGroup(): BelongsTo
    {
        return $this->belongsTo(PrecintoPurchaseGroup::class, 'purchase_group_id');
    }

    public function currentCity(): BelongsTo
    {
        return $this->belongsTo(City::class, 'current_city_id', 'city_id');
    }

    public function movement(): HasOne
    {
        return $this->hasOne(PrecintoMovement::class, 'precinto_id');
    }

    public function movements(): HasMany
    {
        return $this->hasMany(PrecintoMovement::class, 'precinto_id');
    }

    public function latestMovement(): HasOne
    {
        return $this->hasOne(PrecintoMovement::class, 'precinto_id')->latestOfMany('date');
    }

    public function getStatusLabelAttribute(): string
    {
        return match ($this->status) {
            self::STATUS_IN_REGIONAL => 'En regional',
            self::STATUS_DISPATCHED => 'Despachado',
            self::STATUS_DAMAGED => 'Dado de baja por daño',
            self::STATUS_LOST => 'Dado de baja por pérdida/hurto',
            default => 'Disponible',
        };
    }

    public function scopeAvailable($query)
    {
        return $query->where('status', self::STATUS_AVAILABLE);
    }

    public function scopeInCity($query, int $cityId)
    {
        return $query->where('current_city_id', $cityId);
    }

    public function scopeSearch($query, ?string $term)
    {
        if (!$term) {
            return $query;
        }

        $like = '%' . trim($term) . '%';

        return $query->where(function ($sub) use ($like) {
            $sub->where('serial', 'like', $like)
                ->orWhere('serial_normalized', 'like', $like);
        });
    }
}
