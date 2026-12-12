<?php

namespace App\Domains\Stimulation\Models;

use App\Domains\Packages\Models\EquipmentPackage;
use App\Models\Tower;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ChemicalRequest extends Model
{
    /** status => [label, chip class] */
    public const STATUSES = [
        'requested' => ['Awaiting approval', 'warn'],
        'approved' => ['Approved', 'info'],
        'partially_received' => ['Partly received', 'info'],
        'received' => ['Received', 'ok'],
        'rejected' => ['Rejected', 'bad'],
        'cancelled' => ['Cancelled', 'pending'],
        'closed' => ['Closed short', 'pending'],
    ];

    /** Statuses in which stock may still arrive against the request. */
    public const RECEIVABLE = ['approved', 'partially_received'];

    protected $guarded = ['id'];

    protected $casts = ['needed_by' => 'date', 'decided_at' => 'datetime'];

    public function statusLabel(): string
    {
        return self::STATUSES[$this->status][0] ?? ucfirst($this->status);
    }

    public function statusChip(): string
    {
        return self::STATUSES[$this->status][1] ?? 'pending';
    }

    public function lines(): HasMany
    {
        return $this->hasMany(ChemicalRequestLine::class);
    }

    public function site(): BelongsTo
    {
        return $this->belongsTo(Tower::class, 'tower_id');
    }

    public function package(): BelongsTo
    {
        return $this->belongsTo(EquipmentPackage::class, 'equipment_package_id');
    }

    public function requester(): BelongsTo
    {
        return $this->belongsTo(User::class, 'requested_by');
    }

    public function decider(): BelongsTo
    {
        return $this->belongsTo(User::class, 'decided_by');
    }
}
