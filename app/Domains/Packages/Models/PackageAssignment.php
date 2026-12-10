<?php

namespace App\Domains\Packages\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;

class PackageAssignment extends Model
{
    protected $table = 'package_assignments';

    protected $guarded = ['id'];

    protected $casts = ['capabilities' => 'array', 'starts_at' => 'datetime', 'ends_at' => 'datetime'];

    public function package()
    {
        return $this->belongsTo(EquipmentPackage::class, 'equipment_package_id');
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }
}
