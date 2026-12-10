<?php

namespace App\Domains\Packages\Models;

use Illuminate\Database\Eloquent\Model;

class WorkdayPolicy extends Model
{
    protected $table = 'workday_policies';

    protected $guarded = ['id'];

    protected $casts = ['effective_on' => 'date'];
}
