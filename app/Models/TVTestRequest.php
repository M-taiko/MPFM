<?php

namespace App\Models;

use App\Services\CoordinationAccess;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class TVTestRequest extends Model
{
    use HasFactory, SoftDeletes;

    protected $table = 'tv_test_requests';

    protected $fillable = [
        'test_vessel_id',
        'tower_id',
        'oil_field_id',
        'requested_by_user_id',
        'test_date',
        'shift',
        'notes',
        'status',
    ];

    protected $casts = [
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
        if ($user->hasAnyRole(config('well_testing.viewer_roles')) || $user->can('view_live_well_tests') || $user->can('record_live_well_tests')) {
            return $query;
        }

        $dept = (int) Department::where('code', 'WELL_TESTING')->value('id');
        if ($dept && app(CoordinationAccess::class)->coordinates($user, $dept)) {
            return $query;
        }

        return $query->whereHas('wells', fn ($q) => $q->where('supervisor_id', $user->id)->orWhere('operator_id', $user->id)->orWhere('assistant_id', $user->id));
    }
}
