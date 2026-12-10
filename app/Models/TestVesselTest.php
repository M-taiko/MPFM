<?php

namespace App\Models;

use App\Domains\Packages\Models\EquipmentPackage;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

class TestVesselTest extends Model
{
    use HasFactory, SoftDeletes;

    protected $table = 'test_vessel_tests';

    protected $fillable = [
        'test_vessel_id', 'equipment_package_id', 'scheduled_at', 'package_snapshot',
        'user_id',
        'oil_field_id',
        'tower_id',
        'oil_string_id',
        'mpfm_test_id',
        'test_date',
        'shift',
        'oil_rate',
        'gas_rate',
        'water_cut',
        'pressure',
        'temperature',
        'gor',
        'notes', 'api_gravity', 'bsw', 'gas_sg', 'water_sg', 'reading_selection',
        'status',
        'tv_test_request_well_id',
        'reviewed_by_user_id',
        'review_notes',
        'reviewed_at',
    ];

    public function equipmentPackage()
    {
        return $this->belongsTo(EquipmentPackage::class)->withTrashed();
    }

    public function getTestingUnitNameAttribute(): string
    {
        return $this->package_snapshot['name'] ?? $this->equipmentPackage?->name ?? $this->testVessel?->name ?? 'Unspecified unit';
    }

    protected $casts = [
        'scheduled_at' => 'datetime', 'package_snapshot' => 'array',
        'test_date' => 'date', 'reading_selection' => 'array',
        'shift' => 'string',
        'oil_rate' => 'decimal:2',
        'gas_rate' => 'decimal:2',
        'water_cut' => 'decimal:2',
        'pressure' => 'decimal:2',
        'temperature' => 'decimal:2',
        'gor' => 'decimal:2',
        'status' => 'string',
    ];

    /**
     * Get the test vessel that owns this test
     */
    public function testingUnit(): BelongsTo
    {
        return $this->belongsTo(TestVessel::class, 'test_vessel_id');
    }

    /** Historical relationship used by existing reports and string analysis. */
    public function testVessel(): BelongsTo
    {
        return $this->testingUnit();
    }

    /**
     * Get the user who created this test
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * Get the oil field
     */
    public function oilField(): BelongsTo
    {
        return $this->belongsTo(OilField::class);
    }

    /**
     * Get the tower
     */
    public function tower(): BelongsTo
    {
        return $this->belongsTo(Tower::class);
    }

    /**
     * Get the oil string
     */
    public function oilString(): BelongsTo
    {
        return $this->belongsTo(OilString::class, 'oil_string_id');
    }

    /**
     * Get the related MPFM test (if linked)
     */
    public function mpfmTest(): BelongsTo
    {
        return $this->belongsTo(MPFMTest::class, 'mpfm_test_id');
    }

    /**
     * Get the test request well this test is linked to
     */
    public function requestWell()
    {
        return $this->belongsTo(TVTestRequestWell::class, 'tv_test_request_well_id');
    }

    /**
     * Get the user who reviewed this test
     */
    public function reviewedBy()
    {
        return $this->belongsTo(User::class, 'reviewed_by_user_id');
    }

    /**
     * Scope to filter active test vessel tests
     */
    public function scopeVisibleTo($query, User $user)
    {
        if ($user->appointments()->where('job','department_admin')->whereHas('department',fn($d)=>$d->where('code','WELL_TESTING')->where('is_active',true))->exists() || $user->hasAnyRole(config('well_testing.viewer_roles')) || $user->can('view_live_well_tests')) {
            return $query;
        }

        return $query->where(fn ($q) => $q->where('user_id', $user->id)->orWhereHas('requestWell', fn ($q) => $q->where('supervisor_id', $user->id)->orWhere('operator_id', $user->id)->orWhere('assistant_id', $user->id)));
    }

    public function scopeActive($query)
    {
        return $query->where('status', 'approved');
    }

    /**
     * Scope to filter by test vessel
     */
    public function scopeForVessel($query, $vesselId)
    {
        return $query->where('test_vessel_id', $vesselId);
    }

    /**
     * Scope to filter by oil field
     */
    public function scopeForOilField($query, $oilFieldId)
    {
        return $query->where('oil_field_id', $oilFieldId);
    }
}
