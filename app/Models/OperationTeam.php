<?php

namespace App\Models;

use App\Domains\Packages\Models\EquipmentPackage;
use Illuminate\Database\Eloquent\Model;

class OperationTeam extends Model
{
    protected $table = 'operation_teams';

    protected $guarded = ['id'];

    protected $casts = ['archived_at' => 'datetime'];

    public function package()
    {
        return $this->belongsTo(EquipmentPackage::class, 'equipment_package_id');
    }

    public function department()
    {
        return $this->belongsTo(Department::class);
    }

    public function supervisor()
    {
        return $this->belongsTo(User::class, 'supervisor_id');
    }

    public function members()
    {
        return $this->hasMany(OperationTeamMember::class);
    }

    public function activeMembers()
    {
        return $this->members()->whereNull('released_at');
    }
}
