<?php

namespace App\Domains\Stimulation\Models;

use App\Domains\Packages\Models\EquipmentPackage;
use App\Models\Tower;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One immutable ledger row. Never updated or deleted — corrections are new adjustment rows. */
class ChemicalMovement extends Model
{
    public const TYPES = [
        'receipt' => ['Receipt from main warehouse', 'ok'],
        'load' => ['Loaded onto package', 'info'],
        'return' => ['Returned from package', 'pending'],
        'adjustment' => ['Stock adjustment', 'warn'],
        'consumption' => ['Used in operation', 'bad'],
    ];

    protected $guarded = ['id'];

    protected $casts = ['occurred_at' => 'datetime', 'quantity' => 'float', 'site_delta' => 'float', 'package_delta' => 'float'];

    public function chemical(): BelongsTo
    {
        return $this->belongsTo(Chemical::class)->withTrashed();
    }

    public function lot(): BelongsTo
    {
        return $this->belongsTo(ChemicalLot::class, 'chemical_lot_id');
    }

    public function site(): BelongsTo
    {
        return $this->belongsTo(Tower::class, 'tower_id');
    }

    public function package(): BelongsTo
    {
        return $this->belongsTo(EquipmentPackage::class, 'equipment_package_id');
    }

    public function recorder(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recorded_by');
    }

    public function operation(): BelongsTo
    {
        return $this->belongsTo(StimulationOperation::class, 'stimulation_operation_id');
    }

    public function typeLabel(): string
    {
        return self::TYPES[$this->type][0] ?? ucfirst($this->type);
    }
}
