<?php

namespace App\Models;

use App\Domains\Packages\Models\EquipmentPackage;
use App\Domains\Packages\Services\PackageAccess;
use App\Services\CoordinationAccess;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class TVTestRequest extends Model
{
    use HasFactory, SoftDeletes;

    protected $table = 'tv_test_requests';

    protected $fillable = [
        'test_vessel_id', 'equipment_package_id', 'scheduled_at', 'package_snapshot',
        'tower_id',
        'oil_field_id',
        'requested_by_user_id',
        'test_date',
        'shift',
        'notes',
        'status',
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
        'test_date' => 'date',
    ];

    /**
     * Relationships
     */
    public function testVessel()
    {
        return $this->belongsTo(TestVessel::class);
    }

    public function tower()
    {
        return $this->belongsTo(Tower::class);
    }

    public function oilField()
    {
        return $this->belongsTo(OilField::class);
    }

    public function requestedBy()
    {
        return $this->belongsTo(User::class, 'requested_by_user_id');
    }

    public function readings()
    {
        return $this->hasMany(TVTestReading::class, 'tv_test_request_id');
    }

    public function wells()
    {
        return $this->hasMany(TVTestRequestWell::class, 'tv_test_request_id');
    }

    /**
     * Scopes
     */
    public function scopeForOilField($query, $oilFieldId)
    {
        return $query->where('oil_field_id', $oilFieldId);
    }

    public function scopeOpen($query)
    {
        return $query->where('status', 'open');
    }

    public function scopeVisibleToUser($query, User $user)
    {
        if ($user->appointments()->where('job', 'department_admin')->whereHas('department', fn ($q) => $q->where('code', 'WELL_TESTING')->where('is_active', true))->exists() || $user->hasAnyRole(config('well_testing.viewer_roles')) || $user->can('view_live_well_tests') || $user->can('record_live_well_tests')) {
            return $query;
        }

        $dept = (int) Department::where('code', 'WELL_TESTING')->value('id');
        if ($dept && app(CoordinationAccess::class)->coordinates($user, $dept)) {
            return $query;
        }

        return $query->where(function ($scope) use ($user, $dept) {
            $scope->whereHas('wells', fn ($q) => $q->where('supervisor_id', $user->id)->orWhere('operator_id', $user->id)->orWhere('assistant_id', $user->id));
            $scope->orWhereHas('equipmentPackage.assignments', function ($q) use ($user) {
                $q->where('user_id', $user->id)->whereHas('package.department', fn ($d) => $d->where('is_active', true))->where(function ($period) {
                    $period->where(fn ($a) => $a->where('starts_at', '<=', now())->where(fn ($e) => $e->whereNull('ends_at')->orWhere('ends_at', '>', now())))
                        ->orWhere(fn ($a) => $a->where('tv_test_requests.scheduled_at', '>=', now())->whereColumn('starts_at', '<=', 'tv_test_requests.scheduled_at')->where(fn ($e) => $e->whereNull('ends_at')->orWhereColumn('ends_at', '>', 'tv_test_requests.scheduled_at')));
                });
            });
            $scope->orWhereIn('equipment_package_id', app(PackageAccess::class)->activeGrants($user)->where('department_id', $dept)->whereJsonContains('capabilities', 'coordinate')->whereNotNull('equipment_package_id')->select('equipment_package_id'));
        });
    }
}
