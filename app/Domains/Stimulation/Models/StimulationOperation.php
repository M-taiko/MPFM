<?php

namespace App\Domains\Stimulation\Models;

use App\Domains\Packages\Models\EquipmentPackage;
use App\Models\OilString;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class StimulationOperation extends Model
{
    use SoftDeletes;

    /**
     * key => [label, feather icon, colour, group, default stages]
     * default stage = [name, stage_type]. The operator can edit them freely.
     */
    public const TYPES = [
        'matrix_acidizing' => ['Matrix acidizing', 'fe-droplet', '#f87171', 'Acid treatments', [['Pre-flush', 'preflush'], ['Main acid', 'acid'], ['Diverter', 'diverter'], ['Main acid (2)', 'acid'], ['Over-flush', 'overflush']]],
        'acid_wash' => ['Acid wash', 'fe-droplet', '#fb923c', 'Acid treatments', [['Acid wash', 'acid'], ['Over-flush', 'overflush']]],
        'acid_fracturing' => ['Acid fracturing', 'fe-zap', '#ef4444', 'Fracturing', [['Pad', 'pad'], ['Acid', 'acid'], ['Pad (2)', 'pad'], ['Acid (2)', 'acid'], ['Flush', 'overflush']]],
        'hydraulic_fracturing' => ['Hydraulic fracturing', 'fe-zap', '#fbbf24', 'Fracturing', [['Pad', 'pad'], ['Proppant 1', 'proppant'], ['Proppant 2', 'proppant'], ['Proppant 3', 'proppant'], ['Flush', 'overflush']]],
        'tubing_pickling' => ['Tubing pickling', 'fe-filter', '#f59e0b', 'Acid treatments', [['Pickling acid', 'acid'], ['Displacement', 'overflush']]],
        'scale_removal' => ['Scale removal (dissolver)', 'fe-minimize-2', '#a78bfa', 'Chemical treatments', [['Scale dissolver', 'solvent'], ['Soak', 'shutin'], ['Over-flush', 'overflush']]],
        'scale_squeeze' => ['Scale inhibitor squeeze', 'fe-shield', '#8b5cf6', 'Chemical treatments', [['Pre-flush', 'preflush'], ['Scale inhibitor', 'inhibitor'], ['Over-flush', 'overflush'], ['Shut-in', 'shutin']]],
        'solvent_treatment' => ['Solvent treatment (paraffin / asphaltene)', 'fe-wind', '#34d399', 'Chemical treatments', [['Solvent', 'solvent'], ['Soak', 'shutin'], ['Over-flush', 'overflush']]],
        'n2_lift' => ['Nitrogen lift / kick-off', 'fe-wind', '#60a5fa', 'Nitrogen & coiled tubing', [['Nitrogen injection', 'nitrogen']]],
        'ct_cleanout' => ['Coiled tubing cleanout', 'fe-link', '#22d3ee', 'Nitrogen & coiled tubing', [['Run in & circulate', 'other'], ['Cleanout', 'other'], ['Pull out', 'other']]],
        'ct_acidizing' => ['Coiled tubing acidizing', 'fe-link', '#06b6d4', 'Nitrogen & coiled tubing', [['Pre-flush', 'preflush'], ['Acid placement', 'acid'], ['Over-flush', 'overflush']]],
        'sand_consolidation' => ['Sand consolidation', 'fe-layers', '#94a3b8', 'Chemical treatments', [['Pre-flush', 'preflush'], ['Consolidation resin', 'other'], ['After-flush', 'overflush']]],
        'other' => ['Other stimulation job', 'fe-tool', '#94a3b8', 'Other', [['Stage 1', 'other']]],
    ];

    /** key => [label, colour] */
    public const STAGE_TYPES = [
        'preflush' => ['Pre-flush', '#60a5fa'],
        'acid' => ['Acid', '#f87171'],
        'diverter' => ['Diverter', '#fb923c'],
        'pad' => ['Pad', '#a78bfa'],
        'proppant' => ['Proppant', '#fbbf24'],
        'overflush' => ['Over-flush / displacement', '#22d3ee'],
        'solvent' => ['Solvent / dissolver', '#34d399'],
        'inhibitor' => ['Inhibitor', '#8b5cf6'],
        'nitrogen' => ['Nitrogen', '#38bdf8'],
        'shutin' => ['Soak / shut-in', '#64748b'],
        'other' => ['Other', '#94a3b8'],
    ];

    /** status => [label, chip class] */
    public const STATUSES = [
        'planned' => ['Planned', 'pending'],
        'in_progress' => ['In progress', 'info'],
        'completed' => ['Awaiting approval', 'warn'],
        'approved' => ['Approved', 'ok'],
        'cancelled' => ['Cancelled', 'bad'],
    ];

    public const OUTCOMES = ['successful' => ['Successful', 'ok'], 'partial' => ['Partial', 'warn'], 'unsuccessful' => ['Unsuccessful', 'bad']];

    /** Net oil gain thresholds (%) used to suggest the outcome. */
    public const SUCCESS_GAIN_PCT = 25;
    public const PARTIAL_GAIN_PCT = 5;

    protected $guarded = ['id'];

    protected $casts = [
        'planned_date' => 'date', 'started_at' => 'datetime', 'ended_at' => 'datetime', 'approved_at' => 'datetime', 'returned_at' => 'datetime', 'evaluated_at' => 'datetime',
        'interval_top_m' => 'float', 'interval_bottom_m' => 'float', 'design_rate_bpm' => 'float', 'displacement_volume_bbl' => 'float',
        'pre_oil_rate' => 'float', 'pre_gas_rate' => 'float', 'pre_water_cut' => 'float', 'post_oil_rate' => 'float', 'post_gas_rate' => 'float', 'post_water_cut' => 'float',
        'skin_before' => 'float', 'skin_after' => 'float', 'pi_before' => 'float', 'pi_after' => 'float',
    ];

    public function typeLabel(): string
    {
        return self::TYPES[$this->operation_type][0] ?? 'Stimulation job';
    }

    public function typeColor(): string
    {
        return self::TYPES[$this->operation_type][2] ?? '#94a3b8';
    }

    public function typeIcon(): string
    {
        return self::TYPES[$this->operation_type][1] ?? 'fe-tool';
    }

    public function statusLabel(): string
    {
        return self::STATUSES[$this->status][0] ?? ucfirst($this->status);
    }

    public function statusChip(): string
    {
        return self::STATUSES[$this->status][1] ?? 'pending';
    }

    /** Pumping data and chemicals may be entered only while the job is running. */
    public function isRunning(): bool
    {
        return $this->status === 'in_progress';
    }

    public function isFinished(): bool
    {
        return in_array($this->status, ['completed', 'approved'], true);
    }

    /** Oil gain in % of the pre-job rate (null when it cannot be worked out). */
    public function oilGainPct(): ?float
    {
        return $this->pre_oil_rate > 0 && $this->post_oil_rate !== null ? round(($this->post_oil_rate - $this->pre_oil_rate) / $this->pre_oil_rate * 100, 1) : null;
    }

    public function suggestedOutcome(): ?string
    {
        $g = $this->oilGainPct();

        return $g === null ? null : ($g >= self::SUCCESS_GAIN_PCT ? 'successful' : ($g >= self::PARTIAL_GAIN_PCT ? 'partial' : 'unsuccessful'));
    }

    public function well(): BelongsTo
    {
        return $this->belongsTo(OilString::class, 'oil_string_id');
    }

    public function package(): BelongsTo
    {
        return $this->belongsTo(EquipmentPackage::class, 'equipment_package_id');
    }

    public function stages(): HasMany
    {
        return $this->hasMany(StimulationStage::class)->orderBy('seq');
    }

    public function readings(): HasMany
    {
        return $this->hasMany(StimulationReading::class)->orderBy('recorded_at')->orderBy('id');
    }

    /**
     * The newest pumping reading. `readings()` is ordered oldest-first, so a plain latest() would be ignored —
     * reorder() first.
     */
    public function lastReading(): ?StimulationReading
    {
        return $this->readings()->reorder()->orderByDesc('recorded_at')->orderByDesc('id')->first();
    }

    public function consumptions(): HasMany
    {
        return $this->hasMany(ChemicalMovement::class, 'stimulation_operation_id')->where('type', 'consumption');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function starter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'started_by');
    }

    public function completer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'completed_by');
    }

    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
    }
}
