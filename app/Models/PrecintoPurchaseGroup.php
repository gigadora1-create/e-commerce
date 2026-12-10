<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class PrecintoPurchaseGroup extends Model
{
    use HasFactory;

    protected $table = 'precinto_purchase_groups';

    protected $fillable = ['purchase_id', 'type', 'code', 'status', 'quantity'];

    public function purchase(): BelongsTo
    {
        return $this->belongsTo(PrecintoPurchase::class, 'purchase_id');
    }

    public function seals(): HasMany
    {
        return $this->hasMany(Precinto::class, 'purchase_group_id');
    }

    public function getTypeLabelAttribute(): string
    {
        return $this->type === 'CAJA' ? 'Caja' : 'Bolsa';
    }
}
