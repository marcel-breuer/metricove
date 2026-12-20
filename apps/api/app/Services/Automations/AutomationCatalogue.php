<?php

namespace App\Services\Automations;

use App\Enums\ModuleCapability;
use App\Models\HouseholdAutomation;
use App\Models\HouseholdTask;
use App\Models\PantryItem;
use App\Models\ShoppingList;
use App\Models\User;
use App\Models\UtilityMeter;
use App\Models\Vehicle;
use App\Services\Modules\ModuleAccessService;
use App\Services\Notifications\NotificationService;
use App\Services\Pantry\PantryQuantity;
use App\Services\Shopping\ShoppingService;
use App\Services\Tasks\HouseholdTaskService;
use Brick\Math\BigDecimal;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

class AutomationCatalogue
{
    public function __construct(
        private readonly ModuleAccessService $access,
        private readonly ShoppingService $shopping,
        private readonly HouseholdTaskService $tasks,
        private readonly NotificationService $notifications,
    ) {}

    public function subject(User $owner, HouseholdAutomation $rule): PantryItem|UtilityMeter|Vehicle|HouseholdTask
    {
        $module = $rule->trigger->module();
        $this->access->authorize($owner, $module, ModuleCapability::View);
        $subject = $rule->trigger->model()::query()->lockForUpdate()->find($rule->subject_id);
        if ($subject === null) {
            throw new AuthorizationException('The automation source is unavailable.');
        }
        $this->access->authorize($owner, $module, ModuleCapability::View, $subject);

        return $subject;
    }

    public function destination(User $owner, HouseholdAutomation $rule): ?ShoppingList
    {
        if ($rule->action === AutomationAction::CreateTask) {
            $this->access->authorize($owner, 'tasks', ModuleCapability::Create);
        }
        if ($rule->action === AutomationAction::AddShoppingItem) {
            return $this->shopping->automationDestination($owner, (int) $rule->shopping_list_id);
        }

        return null;
    }

    public function checkAudience(PantryItem|UtilityMeter|Vehicle|HouseholdTask $subject, ?ShoppingList $destination, User $owner): void
    {
        if ($destination === null) {
            return;
        }
        if ($destination->isPrivate() ? $destination->ownerUserId() !== $owner->id : $subject->isPrivate()) {
            throw new AuthorizationException('The automation cannot publish to this shopping list.');
        }
    }

    public function marker(User $owner, HouseholdAutomation $rule, PantryItem|UtilityMeter|Vehicle|HouseholdTask $subject, bool $publicOnly): ?string
    {
        return match (true) {
            $subject instanceof PantryItem => $subject->min_quantity !== null && PantryQuantity::compare($subject->quantity, $subject->min_quantity) < 0 ? 'low' : null,
            $subject instanceof UtilityMeter => $this->overdueMeter($owner, $subject, (int) $rule->trigger_threshold, $publicOnly),
            $subject instanceof Vehicle => $this->overdueVehicle($owner, $subject, (int) $rule->trigger_threshold, $publicOnly),
            $subject instanceof HouseholdTask => $this->taskMarker($subject),
        };
    }

    public function taskMarker(HouseholdTask $task): string
    {
        return (string) ($task->completions()->max('id') ?? 0);
    }

    public function execute(User $owner, HouseholdAutomation $rule, Model $subject, int $runId): void
    {
        match ($rule->action) {
            AutomationAction::AddShoppingItem => $rule->action_text === null && $subject instanceof PantryItem
                ? $this->shopping->suggestPantryItem($owner, $rule->subject_id, (int) $rule->shopping_list_id)
                : $this->shopping->addAutomationItem($owner, (int) $rule->shopping_list_id, (string) $rule->action_text),
            AutomationAction::CreateTask => $this->tasks->create($owner, [
                'title' => $rule->action_text, 'visibility' => 'private', 'priority' => 'medium', 'timezone' => 'UTC',
            ]),
            AutomationAction::CreateNotification => $this->notifications->notifyAutomation(
                $owner, $rule->trigger->module(), $subject, (string) $rule->action_text, 'automation:'.$runId,
            ),
        };
    }

    /** @param Builder<Model> $query */
    private function overdueReadingQuery(User $owner, string $module, Builder $query, bool $publicOnly): Builder
    {
        if ($publicOnly) {
            $query->where('is_private', false);
        }

        return $this->access->visibleResources($owner, $module, ModuleCapability::View, $query);
    }

    private function overdueMeter(User $owner, UtilityMeter $meter, int $days, bool $publicOnly): ?string
    {
        /** @var Builder<Model> $readings */
        $readings = $meter->readings()->getQuery();
        $reading = $this->overdueReadingQuery($owner, 'utilities', $readings, $publicOnly)
            ->orderByDesc('reading_date')->orderByDesc('id')->value('reading_date');
        $lastDate = CarbonImmutable::parse($reading ?? $meter->created_at)->startOfDay();

        return $lastDate->addDays($days)->lessThanOrEqualTo(CarbonImmutable::today())
            ? $lastDate->toDateString()
            : null;
    }

    private function overdueVehicle(User $owner, Vehicle $vehicle, int $interval, bool $publicOnly): ?string
    {
        $readings = $this->overdueReadingQuery($owner, 'vehicles', $vehicle->odometerReadings()->getQuery(), $publicOnly);
        $latest = (clone $readings)->orderByDesc('reading_date')->orderByDesc('id')->first();
        if ($latest === null) {
            return null;
        }
        $service = $this->overdueReadingQuery($owner, 'vehicles', $vehicle->maintenanceRecords()->getQuery(), $publicOnly)
            ->whereNotNull('odometer_value')->first();
        $baseline = $service ?? $readings->orderBy('reading_date')->orderBy('id')->first();
        $baselineValue = $service === null ? $baseline?->getAttribute('value') : $service->getAttribute('odometer_value');

        return $baselineValue !== null && BigDecimal::of((string) $latest->getAttribute('value'))->minus((string) $baselineValue)->isGreaterThanOrEqualTo($interval)
            ? ($service === null ? 'reading:' : 'service:').$baseline->getKey()
            : null;
    }
}
