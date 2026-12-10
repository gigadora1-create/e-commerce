<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class PrecintoPackage extends Model
{
    use HasFactory;

    protected $table = 'precinto_packages';

    protected $fillable = [
        'product_id',
        'name',
        'capacity',
        'is_active',
    ];

    protected $casts = [
        'capacity' => 'integer',
        'is_active' => 'boolean',
    ];

    public function product(): BelongsTo
    {
        return $this->belongsTo(PrecintoProduct::class, 'product_id');
    }

    public function seals(): HasMany
    {
        return $this->hasMany(Precinto::class, 'package_id');
    }
}
