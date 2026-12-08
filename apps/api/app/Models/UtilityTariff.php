<?php

namespace App\Models;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** @property CarbonInterface $valid_from */
class UtilityTariff extends Model
{
    protected $fillable = [
        'utility_meter_id', 'valid_from', 'unit_price', 'base_fee_monthly', 'advance_payment_monthly', 'note', 'version',
    ];

    protected function casts(): array
    {
        return [
            'valid_from' => 'immutable_date',
            'unit_price' => 'decimal:6',
            'base_fee_monthly' => 'decimal:2',
            'advance_payment_monthly' => 'decimal:2',
            'version' => 'integer',
        ];
    }

    /** @return BelongsTo<UtilityMeter, $this> */
    public function meter(): BelongsTo
    {
        return $this->belongsTo(UtilityMeter::class, 'utility_meter_id');
    }
}
