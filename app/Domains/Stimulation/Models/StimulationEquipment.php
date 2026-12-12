<?php

namespace App\Domains\Stimulation\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class StimulationEquipment extends Model
{
    use SoftDeletes;

    protected $table = 'stimulation_equipment';

    /** key => [label, feather icon, colour, default capacity unit] */
    public const TYPES = [
        'pump_unit' => ['Pumping unit', 'fe-zap', '#fbbf24', null],
        'acid_tank' => ['Acid / fluid tank', 'fe-database', '#f87171', 'bbl'],
        'blender' => ['Blender / mixer', 'fe-refresh-cw', '#a78bfa', 'bpm'],
        'nitrogen_unit' => ['Nitrogen unit', 'fe-wind', '#60a5fa', 'scf/min'],
        'coiled_tubing' => ['Coiled tubing unit', 'fe-link', '#22d3ee', 'm'],
        'chemical_skid' => ['Chemical additive skid', 'fe-droplet', '#34d399', 'gal'],
        'manifold' => ['Manifold & treating iron', 'fe-git-merge', '#fb923c', null],
        'data_van' => ['Data acquisition van', 'fe-monitor', '#38bdf8', null],
        'transport' => ['Transport / trailer', 'fe-truck', '#94a3b8', null],
        'other' => ['Other equipment', 'fe-tool', '#94a3b8', null],
    ];

    public const STATUSES = [
        'active' => 'Active',
        'maintenance' => 'In maintenance',
        'out_of_service' => 'Out of service',
    ];

    public const CAPACITY_UNITS = ['bbl', 'gal', 'm3', 'L', 'bpm', 'scf/min', 'm', 'ft', 'kg', 'lb'];

    protected $guarded = ['id'];

    protected $casts = [
        'capacity' => 'float',
        'max_rate_bpm' => 'float',
        'certificate_expires_on' => 'date',
        'last_inspection_on' => 'date',
        'next_inspection_on' => 'date',
        'specs' => 'array',
    ];

    public function typeLabel(): string
    {
        return self::TYPES[$this->equipment_type][0] ?? 'Other equipment';
    }

    public function typeIcon(): string
    {
        return self::TYPES[$this->equipment_type][1] ?? 'fe-tool';
    }

    public function typeColor(): string
    {
        return self::TYPES[$this->equipment_type][2] ?? '#94a3b8';
    }

    public function statusLabel(): string
    {
        return self::STATUSES[$this->status] ?? ucfirst((string) $this->status);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function periods(): HasMany
    {
        return $this->hasMany(PackageStimulationEquipment::class);
    }

    /** The package period that is open right now (if any). */
    public function currentPeriod(): ?PackageStimulationEquipment
    {
        return $this->periods()->active()->with('package')->latest('starts_at')->first();
    }

    /**
     * valid | expiring (≤ 30 days) | expired | none.
     * The earlier of the certificate expiry and the next inspection date decides.
     */
    public function certState(): string
    {
        $dates = array_filter([$this->certificate_expires_on, $this->next_inspection_on]);
        if (! $dates) {
            return 'none';
        }
        $soonest = collect($dates)->min();
        if ($soonest->isPast() && ! $soonest->isToday()) {
            return 'expired';
        }

        return now()->startOfDay()->diffInDays($soonest, false) <= 30 ? 'expiring' : 'valid';
    }

    public function scopeActive($q)
    {
        return $q->where('status', 'active');
    }
}
