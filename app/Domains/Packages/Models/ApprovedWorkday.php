<?php

namespace App\Domains\Packages\Models;

use Illuminate\Database\Eloquent\Model;

class ApprovedWorkday extends Model
{
    protected $table = 'approved_workdays';

    protected $guarded = ['id'];

    protected $casts = ['work_date' => 'date', 'calculation' => 'array'];
}
