<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class DepartmentAppointment extends Model
{
    protected $table = 'department_appointments';

    protected $guarded = ['id'];

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function department()
    {
        return $this->belongsTo(Department::class);
    }
}
