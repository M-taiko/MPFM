<?php

namespace App\Domains\Stimulation\Models;

use App\Domains\Packages\Models\EquipmentPackage;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PackageStimulationEquipment extends Model
{
    protected $table = 'package_stimulation_equipment';

    protected $guarded = ['id'];

    protected $casts = ['starts_at' => 'datetime', 'ends_at' => 'datetime'];

    public function package(): BelongsTo
    {
        return $this->belongsTo(EquipmentPackage::class, 'equipment_package_id');
    }

    public function equipment(): BelongsTo
    {
        return $this->belongsTo(StimulationEquipment::class, 'stimulation_equipment_id')->withTrashed();
    }

    /** Periods that have started and not yet ended. */
    public function scopeActive($q)
    {
        return $q->where('starts_at', '<=', now())->where(fn ($q) => $q->whereNull('ends_at')->orWhere('ends_at', '>', now()));
    }
}
