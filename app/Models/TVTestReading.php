<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class TVTestReading extends Model
{
    protected $table = 'tv_test_readings';

    protected $guarded = ['id'];

    protected $casts = [
        'excluded' => 'boolean', 'quality_updated_at' => 'datetime', 'recorded_at' => 'datetime', 'oil_rate' => 'decimal:2', 'gas_rate' => 'decimal:2',
        'water_cut' => 'decimal:2', 'pressure' => 'decimal:2', 'temperature' => 'decimal:2', 'gor' => 'decimal:2',
    ];

    public function well()
    {
        return $this->belongsTo(TVTestRequestWell::class, 'tv_test_request_well_id');
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function request()
    {
        return $this->belongsTo(TVTestRequest::class, 'tv_test_request_id');
    }
}
