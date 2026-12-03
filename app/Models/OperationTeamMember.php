<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class OperationTeamMember extends Model
{
    protected $table = 'operation_team_members';

    protected $guarded = ['id'];

    protected $casts = ['capabilities' => 'array', 'released_at' => 'datetime'];

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function team()
    {
        return $this->belongsTo(OperationTeam::class, 'operation_team_id');
    }
}
