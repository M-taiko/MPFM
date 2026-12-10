<?php

namespace App\Domains\Packages\Models;

use Illuminate\Database\Eloquent\Model;

class PackageAttendance extends Model
{
    protected $table = 'package_attendance';

    protected $guarded = ['id'];

    protected $casts = ['work_date' => 'date'];
}
