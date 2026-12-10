<?php

namespace App\Domains\Packages\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;

class CoordinationGrant extends Model
{
    public function user()
    {
        return $this->belongsTo(User::class);
    }

    protected $table = 'coordination_grants';

    protected $guarded = ['id'];

    protected $casts = ['starts_at' => 'datetime', 'ends_at' => 'datetime', 'revoked_at' => 'datetime', 'capabilities' => 'array'];
}
