<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class PrecintoPurchase extends Model
{
    use HasFactory;

    protected $table = 'precinto_purchases';

    protected $fillable = [
        'product_id',
        'city_id',
        'date',
        'type',
        'status',
        'closed_at',
        'closed_by',
        'quantity',
        'serial_from',
        'serial_to',
        'person',
        'audit',
        'notes',
        'import_key',
        'created_by',
    ];

    protected $casts = [
        'date' => 'date',
        'quantity' => 'integer',
        'audit' => 'boolean',
        'closed_at' => 'datetime',
    ];

    public function product(): BelongsTo
    {
        return $this->belongsTo(PrecintoProduct::class, 'product_id');
    }

    public function city(): BelongsTo
    {
        return $this->belongsTo(City::class, 'city_id', 'city_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function groups(): HasMany
    {
        return $this->hasMany(PrecintoPurchaseGroup::class, 'purchase_id');
    }

    public function closedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'closed_by');
    }

    public function getTypeLabelAttribute(): string
    {
        return $this->type === 'INVENTARIO_INICIAL' ? 'Inventario inicial' : 'Compra';
    }

    public function scopeBetweenDates($query, ?string $from, ?string $to)
    {
        return $query
            ->when($from, fn ($q) => $q->whereDate('date', '>=', $from))
            ->when($to, fn ($q) => $q->whereDate('date', '<=', $to));
    }
}
