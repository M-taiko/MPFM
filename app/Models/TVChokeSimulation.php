<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class TVChokeSimulation extends Model
{
    protected $table = 'tv_choke_simulations';

    protected $guarded = ['id'];

    protected $casts = ['inputs' => 'array', 'results' => 'array'];
}
