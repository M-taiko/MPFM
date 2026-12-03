<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class IntegrityAssessment extends Model
{
    protected $table = 'integrity_assessment_cache';

    public $timestamps = false;

    protected $guarded = ['id'];

    protected $casts = ['assessment' => 'array', 'computed_at' => 'datetime'];

    public function oilString()
    {
        return $this->belongsTo(OilString::class);
    }
}
