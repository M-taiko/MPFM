<?php

namespace App\Domains\Stimulation\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class StimulationStage extends Model
{
    protected $guarded = ['id'];

    protected $casts = ['planned_volume_bbl' => 'float', 'planned_rate_bpm' => 'float'];

    public function operation(): BelongsTo
    {
        return $this->belongsTo(StimulationOperation::class, 'stimulation_operation_id');
    }

    public function chemical(): BelongsTo
    {
        return $this->belongsTo(Chemical::class)->withTrashed();
    }

    public function readings(): HasMany
    {
        return $this->hasMany(StimulationReading::class);
    }

    public function typeLabel(): string
    {
        return StimulationOperation::STAGE_TYPES[$this->stage_type][0] ?? 'Other';
    }

    public function color(): string
    {
        return StimulationOperation::STAGE_TYPES[$this->stage_type][1] ?? '#94a3b8';
    }
}
