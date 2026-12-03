<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class LogImport extends Model
{
    public $incrementing = false;

    protected $keyType = 'string';

    protected $guarded = ['id'];

    protected $casts = ['metadata' => 'array', 'expires_at' => 'datetime'];
}
