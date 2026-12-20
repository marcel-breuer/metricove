<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property string $result
 * @property string|null $error
 * @property CarbonImmutable $ran_at
 */
class HouseholdAutomationRun extends Model
{
    public $timestamps = false;

    protected $fillable = ['result', 'error', 'ran_at'];

    protected function casts(): array
    {
        return ['ran_at' => 'immutable_datetime'];
    }
}
