<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class OperationReservation extends Model
{
    protected $guarded = ['id'];

    protected $casts = ['starts_at' => 'datetime', 'ends_at' => 'datetime', 'issued_on' => 'date', 'expires_on' => 'date'];

    public function equipment()
    {
        return $this->belongsTo(TestVessel::class, 'test_vessel_id');
    }

    public function operator()
    {
        return $this->belongsTo(User::class, 'operator_id');
    }
}
