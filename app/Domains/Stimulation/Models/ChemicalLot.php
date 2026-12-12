<?php

namespace App\Domains\Stimulation\Models;

use App\Models\Tower;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ChemicalLot extends Model
{
    protected $guarded = ['id'];

    protected $casts = ['expires_on' => 'date'];

    public function chemical(): BelongsTo
    {
        return $this->belongsTo(Chemical::class)->withTrashed();
    }

    public function site(): BelongsTo
    {
        return $this->belongsTo(Tower::class, 'tower_id');
    }

    public function movements(): HasMany
    {
        return $this->hasMany(ChemicalMovement::class);
    }

    public function isExpired(): bool
    {
        return $this->expires_on !== null && $this->expires_on->lt(now()->startOfDay());
    }
}
