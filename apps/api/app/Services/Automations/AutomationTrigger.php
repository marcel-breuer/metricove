<?php

namespace App\Services\Automations;

use App\Models\HouseholdTask;
use App\Models\PantryItem;
use App\Models\UtilityMeter;
use App\Models\Vehicle;

enum AutomationTrigger: string
{
    case PantryLow = 'pantry_low';
    case MeterOverdue = 'meter_overdue';
    case VehicleService = 'vehicle_service';
    case TaskCompleted = 'task_completed';

    public function module(): string
    {
        return match ($this) {
            self::PantryLow => 'pantry',
            self::MeterOverdue => 'utilities',
            self::VehicleService => 'vehicles',
            self::TaskCompleted => 'tasks',
        };
    }

    /** @return class-string<PantryItem|UtilityMeter|Vehicle|HouseholdTask> */
    public function model(): string
    {
        return match ($this) {
            self::PantryLow => PantryItem::class,
            self::MeterOverdue => UtilityMeter::class,
            self::VehicleService => Vehicle::class,
            self::TaskCompleted => HouseholdTask::class,
        };
    }
}
