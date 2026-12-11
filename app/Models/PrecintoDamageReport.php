<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PrecintoDamageReport extends Model
{
    public const TYPE_DAMAGED = 'DANADO';
    public const TYPE_LOST = 'PERDIDA';

    protected $table = 'precinto_damage_reports';

    protected $fillable = [
        'precinto_id',
        'serial',
        'type',
        'reason',
        'notes',
        'document_path',
        'document_name',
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

    public function getIsLostAttribute(): bool
    {
        return $this->type === self::TYPE_LOST;
    }

    public function getTypeLabelAttribute(): string
    {
        return $this->is_lost ? 'Pérdida o hurto' : 'Daño';
    }

    public function getHasDocumentAttribute(): bool
    {
        return !empty($this->document_path);
    }
}
