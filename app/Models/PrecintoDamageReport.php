<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PrecintoDamageReport extends Model
{
    protected $table = 'precinto_damage_reports';

    protected $fillable = [
        'precinto_id',
        'serial',
        'reason',
        'notes',
        'reported_by',
        'reported_at',
    ];

    protected $casts = ['reported_at' => 'datetime'];

    public function precinto(): BelongsTo
    {
        return $this->belongsTo(Precinto::class);
    }

    public function reporter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reported_by');
    }
}
