<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class TestVessel extends Model
{
    use HasFactory, SoftDeletes;

    public function scopeAccessibleTo($query, User $user)
    {
        if (! config('packages.enabled') || $user->isStrictAdmin() || $user->hasAnyRole(config('operations.office_roles'))) {
            return $query;
        }
        $ids = Department::active()->get()->filter(fn ($d) => $user->departmentCan($d->code))->pluck('id');

        return $query->where(fn ($q) => $q->whereNull('department_id')->orWhereIn('department_id', $ids));
    }

    public const TYPES = [
        'general' => ['General testing unit', 'fe-box', '#55d7da'],
        'separator' => ['Test separator', 'fe-filter', '#fbbf24'],
        'test_vessel' => ['Test vessel', 'fe-anchor', '#60a5fa'],
        'mpfm' => ['MPFM unit', 'fe-activity', '#a78bfa'],
        'flow_meter' => ['Flow meter', 'fe-sliders', '#34d399'],
        'portable_package' => ['Portable test package', 'fe-truck', '#fb923c'],
        'other' => ['Other equipment', 'fe-tool', '#94a3b8'],
    ];

    public function typeLabel(): string
    {
        return self::TYPES[$this->equipment_type][0] ?? 'General testing unit';
    }

    public function typeIcon(): string
    {
        return self::TYPES[$this->equipment_type][1] ?? 'fe-box';
    }

    public function typeColor(): string
    {
        return self::TYPES[$this->equipment_type][2] ?? '#55d7da';
    }

    public function requests(): HasMany
    {
        return $this->hasMany(TVTestRequest::class, 'test_vessel_id');
    }

    protected $fillable = [
        'department_id', 'name',
        'code',
        'description',
        'oil_field_id',
        'location_id',
        'status', 'equipment_type', 'manufacturer', 'equipment_model', 'serial_number',
    ];

    protected $casts = [
        'status' => 'string',
    ];

    /**
     * Get the oil field that owns this test vessel
     */
    public function oilField(): BelongsTo
    {
        return $this->belongsTo(OilField::class);
    }

    /**
     * Get all test vessel tests for this vessel
     */
    public function tests(): HasMany
    {
        return $this->hasMany(TestVesselTest::class, 'test_vessel_id');
    }

    /**
     * Scope to filter active test vessels
     */
    public function scopeActive($query)
    {
        return $query->where('status', 'active');
    }

    /**
     * Scope to filter by oil field
     */
    public function scopeForOilField($query, $oilFieldId)
    {
        return $query->where('oil_field_id', $oilFieldId);
    }

    public function location(): BelongsTo
    {
        return $this->belongsTo(Location::class);
    }
}
