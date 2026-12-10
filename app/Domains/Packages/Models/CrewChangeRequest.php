<?php

namespace App\Domains\Packages\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;

class CrewChangeRequest extends Model
{
    protected $table = 'crew_change_requests';

    protected $guarded = ['id'];

    protected $casts = ['effective_at' => 'datetime', 'ends_at' => 'datetime', 'reviewed_at' => 'datetime'];

    public function person()
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function requester()
    {
        return $this->belongsTo(User::class, 'requested_by');
    }

    public function package()
    {
        return $this->belongsTo(EquipmentPackage::class, 'equipment_package_id');
    }
}
