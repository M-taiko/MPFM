<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class TVChokeStep extends Model
{
    protected $table = 'tv_choke_steps';

    protected $guarded = ['id'];

    protected $casts = ['started_at' => 'datetime', 'ended_at' => 'datetime'];

    public function readings()
    {
        return $this->hasMany(TVTestReading::class, 'choke_step_id');
    }
}
