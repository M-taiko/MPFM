<?php

namespace App\Domains\Packages\Models;

use App\Models\Tower;
use Illuminate\Database\Eloquent\Model;

class PackageDeployment extends Model
{
    public function site()
    {
        return $this->belongsTo(Tower::class, 'tower_id');
    }

    protected $table = 'package_deployments';

    protected $guarded = ['id'];

    protected $casts = ['starts_at' => 'datetime', 'ends_at' => 'datetime'];
}
