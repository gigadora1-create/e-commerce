<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class PrecintoVehicle extends Model
{
    use HasFactory;

    protected $table = 'precinto_vehicles';

    protected $fillable = [
        'plate',
        'driver',
        'document_number',
        'phone',
        'typology',
        'status',
        'customer_id',
        'city_id',
    ];

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class, 'customer_id', 'customer_id');
    }

    public function city(): BelongsTo
    {
        return $this->belongsTo(City::class, 'city_id', 'city_id');
    }

    public function movements(): HasMany
    {
        return $this->hasMany(PrecintoMovement::class, 'vehicle_plate', 'plate');
    }
}
