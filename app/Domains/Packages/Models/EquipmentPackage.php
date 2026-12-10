<?php

namespace App\Domains\Packages\Models;

use App\Models\Department;
use App\Models\OperationTeam;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class EquipmentPackage extends Model
{
    use SoftDeletes;

    protected $table = 'equipment_packages';

    protected $guarded = ['id'];

    protected $casts = ['deleted_at' => 'datetime'];

    public function grants()
    {
        return $this->hasMany(CoordinationGrant::class);
    }

    public function team()
    {
        return $this->hasOne(OperationTeam::class);
    }

    public function department()
    {
        return $this->belongsTo(Department::class);
    }

    public function assignments()
    {
        return $this->hasMany(PackageAssignment::class);
    }

    public function deployments()
    {
        return $this->hasMany(PackageDeployment::class);
    }
}
