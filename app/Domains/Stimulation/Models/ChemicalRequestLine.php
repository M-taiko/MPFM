<?php

namespace App\Domains\Stimulation\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ChemicalRequestLine extends Model
{
    protected $guarded = ['id'];

    protected $casts = ['quantity' => 'float'];

    public function request(): BelongsTo
    {
        return $this->belongsTo(ChemicalRequest::class, 'chemical_request_id');
    }

    public function chemical(): BelongsTo
    {
        return $this->belongsTo(Chemical::class)->withTrashed();
    }

    public function receipts(): HasMany
    {
        return $this->hasMany(ChemicalMovement::class, 'chemical_request_line_id');
    }

    public function receivedQuantity(): float
    {
        return (float) $this->receipts()->where('type', 'receipt')->sum('quantity');
    }
}
