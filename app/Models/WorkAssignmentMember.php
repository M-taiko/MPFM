<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class WorkAssignmentMember extends Model
{
    public $timestamps = false;

    protected $guarded = ['id'];

    public function assignment()
    {
        return $this->belongsTo(WorkAssignment::class, 'work_assignment_id');
    }
}
