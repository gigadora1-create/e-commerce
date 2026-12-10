<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PrecintoCount extends Model
{
    use HasFactory;

    protected $table = 'precinto_counts';

    protected $fillable = [
        'product_id',
        'city_id',
        'date',
        'quantity',
        'notes',
        'user_id',
    ];

    protected $casts = [
        'date' => 'date',
        'quantity' => 'integer',
    ];

    public function product(): BelongsTo
    {
        return $this->belongsTo(PrecintoProduct::class, 'product_id');
    }

    public function city(): BelongsTo
    {
        return $this->belongsTo(City::class, 'city_id', 'city_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
