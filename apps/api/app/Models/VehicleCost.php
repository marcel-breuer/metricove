<?php

namespace App\Models;

use App\Contracts\ModuleResource;
use App\Models\Concerns\HasResourcePermissions;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $vehicle_id
 * @property string|null $invoice_path
 * @property string|null $invoice_name
 * @property string|null $invoice_mime
 */
class VehicleCost extends Model implements ModuleResource
{
    use HasResourcePermissions;

    protected $fillable = [
        'vehicle_id',
        'owner_user_id',
        'created_by_user_id',
        'is_private',
        'category',
        'amount',
        'currency',
        'period_start',
        'period_end',
        'period',
        'description',
        'fuel_liters',
        'fuel_unit_price',
        'fuel_odometer_value',
        'fuel_full_tank',
        'charging_kwh',
        'charging_unit_price',
        'charging_odometer_value',
        'charging_charger_type',
        'charging_start_soc',
        'charging_end_soc',
        'charging_full_charge',
        'charging_location',
        'external_session_id',
        'invoice_path',
        'invoice_name',
        'invoice_mime',
    ];

    protected function casts(): array
    {
        return [
            'is_private' => 'boolean',
            'fuel_full_tank' => 'boolean',
            'charging_full_charge' => 'boolean',
            'amount' => 'decimal:2',
            'period_start' => 'date:Y-m-d',
            'period_end' => 'date:Y-m-d',
            'fuel_liters' => 'decimal:3',
            'fuel_unit_price' => 'decimal:4',
            'fuel_odometer_value' => 'decimal:3',
            'charging_kwh' => 'decimal:3',
            'charging_unit_price' => 'decimal:4',
            'charging_odometer_value' => 'decimal:3',
        ];
    }

    public function vehicle(): BelongsTo
    {
        return $this->belongsTo(Vehicle::class);
    }

    public function moduleKey(): string
    {
        return 'vehicles';
    }

    public function ownerUserId(): ?int
    {
        return $this->owner_user_id === null ? null : (int) $this->owner_user_id;
    }

    public function isPrivate(): bool
    {
        return (bool) $this->is_private;
    }
}
