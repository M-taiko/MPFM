<?php

namespace App\Domains\Stimulation\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class StimulationReading extends Model
{
    protected $guarded = ['id'];

    protected $casts = ['recorded_at' => 'datetime', 'treating_pressure_psi' => 'float', 'annulus_pressure_psi' => 'float', 'bhp_psi' => 'float', 'rate_bpm' => 'float', 'cumulative_volume_bbl' => 'float'];

    public function operation(): BelongsTo
    {
        return $this->belongsTo(StimulationOperation::class, 'stimulation_operation_id');
    }

    public function stage(): BelongsTo
    {
        return $this->belongsTo(StimulationStage::class, 'stimulation_stage_id');
    }

    public function recorder(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recorded_by');
    }
}
