<?php

namespace App\Models;

use App\Services\Automations\AutomationAction;
use App\Services\Automations\AutomationTrigger;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * @property int $id
 * @property int $owner_user_id
 * @property string $name
 * @property bool $is_private
 * @property bool $enabled
 * @property AutomationTrigger $trigger
 * @property int $subject_id
 * @property int|null $trigger_threshold
 * @property AutomationAction $action
 * @property int|null $shopping_list_id
 * @property string|null $action_text
 * @property string|null $trigger_marker
 */
class HouseholdAutomation extends Model
{
    protected $fillable = [
        'owner_user_id', 'name', 'is_private', 'enabled', 'trigger', 'subject_id',
        'trigger_threshold', 'action', 'shopping_list_id', 'action_text', 'trigger_marker',
    ];

    protected function casts(): array
    {
        return [
            'is_private' => 'boolean',
            'enabled' => 'boolean',
            'trigger' => AutomationTrigger::class,
            'action' => AutomationAction::class,
            'owner_user_id' => 'integer',
            'subject_id' => 'integer',
            'trigger_threshold' => 'integer',
            'shopping_list_id' => 'integer',
        ];
    }

    /** @return HasMany<HouseholdAutomationRun, $this> */
    public function runs(): HasMany
    {
        return $this->hasMany(HouseholdAutomationRun::class);
    }

    /** @return HasOne<HouseholdAutomationRun, $this> */
    public function lastRun(): HasOne
    {
        return $this->hasOne(HouseholdAutomationRun::class)->latestOfMany();
    }
}
