<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class PrecintoProduct extends Model
{
    use HasFactory;

    public const PACKAGING_BAG = 'BOLSA';
    public const PACKAGING_BOX = 'CAJA';

    protected $table = 'precinto_products';

    protected $fillable = [
        'code',
        'description',
        'packaging_type',
        'is_active',
    ];

    protected $casts = [
        'is_active' => 'boolean',
    ];

    public function packages(): HasMany
    {
        return $this->hasMany(PrecintoPackage::class, 'product_id');
    }

    public function seals(): HasMany
    {
        return $this->hasMany(Precinto::class, 'product_id');
    }

    public function purchases(): HasMany
    {
        return $this->hasMany(PrecintoPurchase::class, 'product_id');
    }

    public function getPackagingLabelAttribute(): string
    {
        return $this->packaging_type === self::PACKAGING_BOX ? 'Caja' : 'Bolsa';
    }
}
