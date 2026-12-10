<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class TVTestRequestWell extends Model
{
    use HasFactory;

    protected $table = 'tv_test_request_wells';

    protected $fillable = [
        'tv_test_request_id',
        'oil_string_id',
        'test_vessel_test_id',
        'started_by_user_id',
        'status',
        'measurements_finished_at','measurements_finished_by','started_at', 'supervisor_id', 'operator_id', 'assistant_id', 'team_id',
    ];

    protected $casts = [
        'started_at' => 'datetime', 'measurements_finished_at'=>'datetime',
    ];

    /**
     * Relationships
     */
    public function request()
    {
        return $this->belongsTo(TVTestRequest::class, 'tv_test_request_id');
    }

    public function oilString()
    {
        return $this->belongsTo(OilString::class);
    }

    public function testVesselTest()
    {
        return $this->belongsTo(TestVesselTest::class, 'test_vessel_test_id');
    }

    public function supervisor()
    {
        return $this->belongsTo(User::class, 'supervisor_id');
    }

    public function operator()
    {
        return $this->belongsTo(User::class, 'operator_id');
    }

    public function assistant()
    {
        return $this->belongsTo(User::class, 'assistant_id');
    }

    public function team()
    {
        return $this->belongsTo(OperationTeam::class, 'team_id');
    }

    public function chokeSteps()
    {
        return $this->hasMany(TVChokeStep::class, 'tv_test_request_well_id');
    }

    public function simulations()
    {
        return $this->hasMany(TVChokeSimulation::class, 'tv_test_request_well_id');
    }

    public function readings()
    {
        return $this->hasMany(TVTestReading::class, 'tv_test_request_well_id');
    }

    public function startedBy()
    {
        return $this->belongsTo(User::class, 'started_by_user_id');
    }
}
