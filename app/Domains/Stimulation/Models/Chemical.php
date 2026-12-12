<?php

namespace App\Domains\Stimulation\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Chemical extends Model
{
    use SoftDeletes;

    /** key => [label, colour] */
    public const CATEGORIES = [
        'acid' => ['Acid', '#f87171'],
        'inhibitor' => ['Corrosion / iron control', '#fbbf24'],
        'surfactant' => ['Surfactant / demulsifier', '#34d399'],
        'solvent' => ['Solvent / mutual solvent', '#a78bfa'],
        'diverter' => ['Diverter', '#fb923c'],
        'gelling' => ['Gelling agent / breaker', '#22d3ee'],
        'proppant' => ['Proppant', '#94a3b8'],
        'gas' => ['Gas (N2 / CO2)', '#60a5fa'],
        'other' => ['Other', '#94a3b8'],
    ];

    public const UNITS = ['gal', 'bbl', 'L', 'm3', 'kg', 'lb', 't'];

    protected $guarded = ['id'];

    protected $casts = ['reorder_level' => 'float', 'density_sg' => 'float', 'is_active' => 'boolean'];

    public function categoryLabel(): string
    {
        return self::CATEGORIES[$this->category][0] ?? 'Other';
    }

    public function categoryColor(): string
    {
        return self::CATEGORIES[$this->category][1] ?? '#94a3b8';
    }

    public function lots(): HasMany
    {
        return $this->hasMany(ChemicalLot::class);
    }

    public function movements(): HasMany
    {
        return $this->hasMany(ChemicalMovement::class);
    }
}
