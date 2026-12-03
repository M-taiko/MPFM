<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class OilField extends Model
{
    use HasFactory, SoftDeletes;

    public const ENVIRONMENTS = [
        'onshore' => ['Onshore', '#fbbf24', 'fe-sun'],
        'offshore' => ['Offshore', '#38bdf8', 'fe-anchor'],
        'nearshore' => ['Shallow water', '#2dd4bf', 'fe-droplet'],
        'island' => ['Island', '#a78bfa', 'fe-flag'],
    ];

    public function envLabel(): string
    {
        return self::ENVIRONMENTS[$this->environment][0] ?? 'Unclassified';
    }

    public function envColor(): string
    {
        return self::ENVIRONMENTS[$this->environment][1] ?? '#94a3b8';
    }

    public function envIcon(): string
    {
        return self::ENVIRONMENTS[$this->environment][2] ?? 'fe-map-pin';
    }

    public function oilStrings(): \Illuminate\Database\Eloquent\Relations\HasManyThrough
    {
        return $this->hasManyThrough(OilString::class, Tower::class);
    }

    protected $fillable = [
        'name',
        'code',
        'description',
        'location',
        'location_id', // Legacy archive reference
        'environment', 'latitude', 'longitude', 'water_depth_m',
        'status',
    ];

    protected $casts = [
        'status' => 'string',
        'latitude' => 'float', 'longitude' => 'float', 'water_depth_m' => 'float',
    ];

    public function locationRef(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo(Location::class, 'location_id');
    }

    /**
     * Get all towers for this oil field
     */
    public function towers(): HasMany
    {
        return $this->hasMany(Tower::class);
    }

    /**
     * Get all MPFM operational plans for this oil field
     */
    public function mpfmOperationalPlans(): HasMany
    {
        return $this->hasMany(MPFMOperationalPlan::class);
    }

    /**
     * Get all MPFM tests for this oil field
     */
    public function mpfmTests(): HasMany
    {
        return $this->hasMany(MPFMTest::class);
    }

    /**
     * Get all test vessels for this oil field
     */
    public function testVessels(): HasMany
    {
        return $this->hasMany(TestVessel::class);
    }

    /**
     * Scope to filter active oil fields
     */
    public function scopeActive($query)
    {
        return $query->where('status', 'active');
    }
}
