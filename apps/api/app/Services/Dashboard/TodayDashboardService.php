<?php

namespace App\Services\Dashboard;

use App\Models\ModuleUserPermission;
use App\Models\User;
use App\Services\Analytics\AnalyticsService;
use App\Services\MealPlanning\MealPlanningService;
use App\Services\Modules\ModuleStateService;
use App\Services\Pantry\PantryService;
use App\Services\Reminders\ReminderService;
use App\Services\Shopping\ShoppingService;
use App\Services\Tasks\HouseholdTaskService;
use App\Services\Utilities\UtilityService;
use App\Services\Vehicles\VehicleService;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

class TodayDashboardService
{
    public function __construct(
        private readonly ModuleStateService $states,
        private readonly HouseholdTaskService $tasks,
        private readonly ReminderService $reminders,
        private readonly MealPlanningService $meals,
        private readonly ShoppingService $shopping,
        private readonly PantryService $pantry,
        private readonly UtilityService $utilities,
        private readonly VehicleService $vehicles,
        private readonly AnalyticsService $analytics,
    ) {}

    /** @return array<string, mixed> */
    public function today(User $actor, ?int $shoppingListId = null): array
    {
        $permissions = $this->enabledPermissions($actor);
        $canView = static fn (string $module): bool => $permissions->get($module)->can_view ?? false;
        $canCreate = static fn (string $module): bool => $permissions->get($module)->can_create ?? false;

        $today = CarbonImmutable::today();
        $weekEnd = $today->endOfWeek()->toDateString();
        $cards = [];
        $hasRecords = false;

        $taskRows = [];
        if ($canView('tasks')) {
            $hasRecords = $this->tasks->hasVisible($actor);
            // Two days past week end covers every task timezone; the local date is checked below.
            $openTasks = $this->tasks->index($actor, ['status' => 'open', 'due_before' => $today->endOfWeek()->addDays(2)]);
            $taskRows = collect($openTasks)
                ->filter(static function (array $task) use ($weekEnd): bool {
                    $dueDate = CarbonImmutable::parse($task['due_at'])
                        ->setTimezone($task['timezone'] ?: config('app.timezone'))
                        ->toDateString();

                    return $dueDate <= $weekEnd;
                })
                ->map(static function (array $task) use ($today): array {
                    $dueDate = CarbonImmutable::parse($task['due_at'])
                        ->setTimezone($task['timezone'] ?: config('app.timezone'))
                        ->toDateString();

                    return [
                        ...$task,
                        'due_state' => $dueDate < $today->toDateString() ? 'overdue' : ($dueDate === $today->toDateString() ? 'today' : 'this_week'),
                    ];
                })
                ->take(12)
                ->values()
                ->all();
        }

        $reminderRows = $this->dueReminders($actor, $today);

        if ($canView('tasks') || $reminderRows !== []) {
            $cards['due'] = ['tasks' => $taskRows, 'reminders' => $reminderRows];
        }
        $hasRecords = $hasRecords || $reminderRows !== [];

        if ($canView('meal_planning')) {
            $weekStart = $today->startOfWeek()->toDateString();
            $week = $this->meals->week($actor, $weekStart);
            $todayMeals = array_values(array_filter($week['slots'], static fn (array $slot): bool => $slot['planned_for'] === $today->toDateString()));
            $cards['meals'] = ['slots' => $todayMeals];
            $hasRecords = $hasRecords || $week['slots'] !== [];
        }

        if ($canView('shopping')) {
            $lists = $this->shopping->index($actor);
            $hasRecords = $hasRecords || $lists !== [];
            $activeList = $lists[0] ?? null;
            if ($shoppingListId !== null) {
                $activeList = collect($lists)->firstWhere('id', $shoppingListId) ?? $activeList;
            } elseif ($activeList !== null && $activeList['open_item_count'] === 0) {
                $activeList = collect($lists)->first(static fn (array $list): bool => $list['open_item_count'] > 0) ?? $activeList;
            }
            $items = [];
            if ($activeList !== null) {
                $items = array_values(array_filter(
                    $this->shopping->show($actor, (int) $activeList['id'])['items'],
                    static fn (array $item): bool => ! $item['is_checked'],
                ));
            }
            $cards['shopping'] = ['lists' => $lists, 'active_list' => $activeList, 'items' => $items];
        }

        if ($canView('pantry')) {
            $pantryItems = $this->pantry->index($actor);
            $cards['pantry'] = ['items' => array_values(array_filter(
                $pantryItems,
                static fn (array $item): bool => in_array($item['expiry_status'], ['today', 'soon'], true),
            ))];
            $hasRecords = $hasRecords || $pantryItems !== [];
        }

        if ($canView('utilities') || $canView('vehicles')) {
            $readings = [];
            if ($canView('utilities')) {
                $hasRecords = $hasRecords || $this->utilities->hasVisibleMeters($actor);
                $readings['utilities'] = $this->utilities->latestReadings($actor);
                $readings['can_add_utility'] = $canCreate('utilities');
            }
            if ($canView('vehicles')) {
                $vehicles = $this->vehicles->index($actor);
                $hasRecords = $hasRecords || $vehicles !== [];
                $readings['vehicles'] = $this->vehicles->latestOdometerReadings($actor);
                $readings['can_add_vehicle'] = $canCreate('vehicles');
            }
            $cards['readings'] = $readings;
        }

        if ($canView('analytics')) {
            $analytics = $this->analytics->dashboard($actor);
            $widgets = array_values(array_filter($analytics['widgets'], static fn (array $widget): bool => $widget['available']));
            $cards['analytics'] = ['widgets' => $widgets];
            $hasRecords = $hasRecords || $widgets !== [];
        }

        $onboardingModules = [];
        foreach (['shopping', 'tasks', 'meal_planning', 'pantry', 'utilities', 'vehicles', 'recipes', 'notes'] as $module) {
            if ($canCreate($module)) {
                $onboardingModules[] = $module;
            }
        }

        return [
            'date' => $today->toDateString(),
            'first_run' => ! $hasRecords,
            'onboarding_modules' => $onboardingModules,
            'cards' => $cards,
        ];
    }

    /** @return list<string> */
    public function availableWidgets(User $actor): array
    {
        $permissions = $this->enabledPermissions($actor);
        $canView = static fn (string $module): bool => $permissions->get($module)->can_view ?? false;

        return array_keys(array_filter([
            'due' => $canView('tasks') || $this->dueReminders($actor, CarbonImmutable::today()) !== [],
            'meals' => $canView('meal_planning'),
            'shopping' => $canView('shopping'),
            'pantry' => $canView('pantry'),
            'readings' => $canView('utilities') || $canView('vehicles'),
            'analytics' => $canView('analytics'),
        ]));
    }

    /** @return Collection<string, ModuleUserPermission> */
    private function enabledPermissions(User $actor): Collection
    {
        return ModuleUserPermission::query()
            ->where('user_id', $actor->id)
            ->whereIn('module_key', $this->states->enabledKeys())
            ->get()
            ->keyBy('module_key');
    }

    /** @return list<array<string, mixed>> */
    private function dueReminders(User $actor, CarbonImmutable $today): array
    {
        $weekEnd = $today->endOfWeek()->toDateString();

        return collect($this->reminders->index($actor)['reminders'])
            ->filter(static fn (array $reminder): bool => $reminder['due_on'] <= $weekEnd)
            ->map(static fn (array $reminder): array => [
                ...$reminder,
                'due_state' => $reminder['due_on'] < $today->toDateString() ? 'overdue' : ($reminder['due_on'] === $today->toDateString() ? 'today' : 'this_week'),
            ])
            ->take(12)
            ->values()
            ->all();

    }
}
