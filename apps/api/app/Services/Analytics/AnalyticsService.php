<?php

namespace App\Services\Analytics;

use App\Enums\ModuleCapability;
use App\Exceptions\ModuleDisabled;
use App\Exceptions\ModuleNotFound;
use App\Models\AnalyticsWidget;
use App\Models\HouseholdTask;
use App\Models\MealPlanSlot;
use App\Models\PantryItem;
use App\Models\Recipe;
use App\Models\User;
use App\Models\UtilityMeter;
use App\Models\UtilityReading;
use App\Models\Vehicle;
use App\Models\VehicleCost;
use App\Services\Modules\ModuleAccessService;
use App\Services\Modules\ModuleStateService;
use App\Services\Utilities\CalendarConsumption;
use App\Services\Vehicles\VehicleService;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class AnalyticsService
{
    private const MAX_WIDGETS = 12;

    /** @var array<string, array{label: string, description: string, table_label: string, date_column: string, measure_columns: list<string>, group_columns: list<string>, source_module: string, source_label: string, scale: int}> */
    private const METRICS = [
        'utilities.consumption' => [
            'label' => 'Utility consumption',
            'description' => 'Consumption spread across the days between consecutive visible meter readings.',
            'table_label' => 'Utility meter readings',
            'date_column' => 'reading_date',
            'measure_columns' => ['value', 'change'],
            'group_columns' => ['unit', 'meter'],
            'source_module' => 'utilities',
            'source_label' => 'Utilities',
            'scale' => 6,
        ],
        'vehicles.distance' => [
            'label' => 'Distance travelled',
            'description' => 'Distance between consecutive visible odometer readings.',
            'table_label' => 'Vehicle odometer readings',
            'date_column' => 'reading_date',
            'measure_columns' => ['value', 'change'],
            'group_columns' => ['unit', 'vehicle'],
            'source_module' => 'vehicles',
            'source_label' => 'Vehicles',
            'scale' => 3,
        ],
    ];

    public function __construct(
        private readonly ModuleAccessService $access,
        private readonly ModuleStateService $states,
        private readonly VehicleService $vehicles,
        private readonly CalendarConsumption $calendarConsumption,
    ) {}

    /** @return array<string, array{label: string, description: string, table_label: string, date_column: string, measure_columns: list<string>, group_columns: list<string>, source_module: string, source_label: string, scale: int}> */
    public static function metrics(): array
    {
        return self::METRICS;
    }

    /** @return list<array{key: string, label: string, description: string, source_module: string, source_label: string, table_label: string, date_column: string, measure_columns: list<string>, group_columns: list<string>}> */
    public function catalog(User $actor): array
    {
        $this->access->authorize($actor, 'analytics', ModuleCapability::View);
        $catalog = [];

        foreach (self::METRICS as $key => $metric) {
            if (! $this->canViewSource($actor, $metric['source_module'])) {
                continue;
            }

            $catalog[] = [
                'key' => $key,
                'label' => $metric['label'],
                'description' => $metric['description'],
                'source_module' => $metric['source_module'],
                'source_label' => $metric['source_label'],
                'table_label' => $metric['table_label'],
                'date_column' => $metric['date_column'],
                'measure_columns' => $metric['measure_columns'],
                'group_columns' => $metric['group_columns'],
            ];
        }

        return $catalog;
    }

    /** @return array{catalog: list<array<string, mixed>>, widgets: list<array<string, mixed>>} */
    public function dashboard(User $actor): array
    {
        $this->access->authorize($actor, 'analytics', ModuleCapability::View);
        $catalog = $this->catalog($actor);
        $available = array_fill_keys(array_column($catalog, 'key'), true);
        $widgets = AnalyticsWidget::query()
            ->where('user_id', $actor->id)
            ->orderBy('position')
            ->orderBy('id')
            ->get();
        $rawMetrics = [];
        $result = [];

        foreach ($widgets as $widget) {
            $isAvailable = isset($available[$widget->metric_key]);
            $cacheKey = implode('.', [$widget->metric_key, $widget->measure_key, $widget->group_key]);

            if ($isAvailable && ! array_key_exists($cacheKey, $rawMetrics)) {
                $rawMetrics[$cacheKey] = $this->aggregate($actor, $widget->metric_key, $widget->measure_key, $widget->group_key);
            }

            $result[] = [
                ...$this->presentWidget($widget),
                'available' => $isAvailable,
                'periods' => $isAvailable ? $this->periods($widget->range_key) : [],
                'series' => $isAvailable ? $this->renderSeries($rawMetrics[$cacheKey], $widget->range_key, self::METRICS[$widget->metric_key]['scale']) : [],
            ];
        }

        return ['catalog' => $catalog, 'widgets' => $result];
    }

    /** @return array<string, mixed> */
    public function report(User $actor, int $year, ?int $month = null): array
    {
        $this->access->authorize($actor, 'analytics', ModuleCapability::View);
        abort_if($year < 2000 || $year > 2100 || ($month !== null && ($month < 1 || $month > 12)), 422);
        $start = CarbonImmutable::create($year, $month ?? 1, 1)->startOfMonth();
        $end = $month === null ? $start->endOfYear() : $start->endOfMonth();
        $length = $month === null ? 12 : 1;
        $previousStart = $start->subMonths($length);
        $previousEnd = $start->subDay();
        $sections = [];

        $periods = [$start, $end, $previousStart, $previousEnd];
        foreach (['utilities', 'vehicles', 'tasks', 'meal_planning', 'recipes', 'shopping', 'pantry'] as $module) {
            if (! $this->canViewSource($actor, $module)) {
                continue;
            }
            $sections[$module] = match ($module) {
                'utilities' => $this->utilityReport($actor, ...$periods),
                'vehicles' => $this->vehicleReport($actor, ...$periods),
                'tasks' => $this->taskReport($actor, ...$periods),
                'meal_planning' => $this->mealPlanReport($actor, ...$periods),
                'recipes' => $this->recipeReport($actor, ...$periods),
                'shopping' => $this->shoppingReport($actor, ...$periods),
                'pantry' => $this->pantryReport($actor, ...$periods),
            };
        }

        return ['period' => ['year' => $year, 'month' => $month, 'from' => $start->toDateString(), 'to' => $end->toDateString()], 'comparison' => ['from' => $previousStart->toDateString(), 'to' => $previousEnd->toDateString()], 'sections' => $sections];
    }

    /** @return array<string, mixed> */
    private function utilityReport(User $actor, CarbonImmutable $start, CarbonImmutable $end, CarbonImmutable $previousStart, CarbonImmutable $previousEnd): array
    {
        $current = $this->sumDailyByLabel($this->utilityConsumption($actor, $start->toDateString(), $end->toDateString(), 'change', 'unit'), 6);
        $previous = $this->sumDailyByLabel($this->utilityConsumption($actor, $previousStart->toDateString(), $previousEnd->toDateString(), 'change', 'unit'), 6);
        $readings = $this->visibleUtilityReadings($actor);

        return [
            'readings' => $this->comparison(
                (clone $readings)->whereBetween('reading_date', [$start->toDateString(), $end->toDateString()])->count(),
                (clone $readings)->whereBetween('reading_date', [$previousStart->toDateString(), $previousEnd->toDateString()])->count(),
            ),
            'breakdown' => $this->compareBreakdowns($current, $previous, 6),
        ];
    }

    /** @return array<string, mixed> */
    private function vehicleReport(User $actor, CarbonImmutable $start, CarbonImmutable $end, CarbonImmutable $previousStart, CarbonImmutable $previousEnd): array
    {
        $currentDistance = $this->sumDailyByLabel($this->vehicleDistance($actor, $start->toDateString(), $end->toDateString(), 'change', 'unit'), 3);
        $previousDistance = $this->sumDailyByLabel($this->vehicleDistance($actor, $previousStart->toDateString(), $previousEnd->toDateString(), 'change', 'unit'), 3);
        $costs = $this->visibleVehicleCosts($actor);
        $currentCosts = $this->vehicleCostsByCurrency(clone $costs, $start, $end);
        $previousCosts = $this->vehicleCostsByCurrency(clone $costs, $previousStart, $previousEnd);

        return [
            'distance_breakdown' => $this->compareBreakdowns($currentDistance, $previousDistance, 3),
            'cost_breakdown' => $this->compareBreakdowns($currentCosts, $previousCosts, 2),
        ];
    }

    /** @return array<string, mixed> */
    private function taskReport(User $actor, CarbonImmutable $start, CarbonImmutable $end, CarbonImmutable $previousStart, CarbonImmutable $previousEnd): array
    {
        $tasks = $this->visibleResources($actor, HouseholdTask::class, 'household_tasks', HouseholdTask::query())->select('household_tasks.id');

        return $this->comparison(
            DB::table('household_task_completions')->whereIn('task_id', $tasks)->whereBetween('completed_at', [$start, $end])->count(),
            DB::table('household_task_completions')->whereIn('task_id', $tasks)->whereBetween('completed_at', [$previousStart, $previousEnd])->count(),
        );
    }

    /** @return array<string, mixed> */
    private function mealPlanReport(User $actor, CarbonImmutable $start, CarbonImmutable $end, CarbonImmutable $previousStart, CarbonImmutable $previousEnd): array
    {
        $meals = $this->visibleResources($actor, MealPlanSlot::class, 'meal_plan_slots', MealPlanSlot::query());

        return $this->comparison(
            (clone $meals)->whereBetween('cooked_at', [$start, $end])->whereNotNull('recipe_id')->count(),
            (clone $meals)->whereBetween('cooked_at', [$previousStart, $previousEnd])->whereNotNull('recipe_id')->count(),
        );
    }

    /** @return array<string, mixed> */
    private function recipeReport(User $actor, CarbonImmutable $start, CarbonImmutable $end, CarbonImmutable $previousStart, CarbonImmutable $previousEnd): array
    {
        $recipes = $this->visibleResources($actor, Recipe::class, 'recipes', Recipe::query())->select('recipes.id');
        $cooks = DB::table('recipe_cookings')->whereIn('recipe_id', $recipes)->whereNull('meal_plan_slot_id');

        return $this->comparison(
            (clone $cooks)->whereBetween('created_at', [$start, $end])->count(),
            (clone $cooks)->whereBetween('created_at', [$previousStart, $previousEnd])->count(),
        );
    }

    /** @return array<string, mixed> */
    private function pantryReport(User $actor, CarbonImmutable $start, CarbonImmutable $end, CarbonImmutable $previousStart, CarbonImmutable $previousEnd): array
    {
        $items = $this->visibleResources($actor, PantryItem::class, 'pantry_items', PantryItem::query())->select('pantry_items.id');

        return $this->comparison(
            DB::table('pantry_stock_movements')->whereIn('pantry_item_id', $items)->whereBetween('created_at', [$start, $end])->count(),
            DB::table('pantry_stock_movements')->whereIn('pantry_item_id', $items)->whereBetween('created_at', [$previousStart, $previousEnd])->count(),
        );
    }

    /** @return array<string, mixed> */
    private function shoppingReport(User $actor, CarbonImmutable $start, CarbonImmutable $end, CarbonImmutable $previousStart, CarbonImmutable $previousEnd): array
    {
        $events = DB::table('shopping_list_events')
            ->join('shopping_lists', 'shopping_lists.id', '=', 'shopping_list_events.shopping_list_id')
            ->where(fn (QueryBuilder $query) => $query->where('shopping_lists.is_private', false)->orWhere('shopping_lists.owner_user_id', $actor->id));

        return $this->comparison(
            (clone $events)->whereBetween('shopping_list_events.created_at', [$start, $end])->count(),
            (clone $events)->whereBetween('shopping_list_events.created_at', [$previousStart, $previousEnd])->count(),
        );
    }

    /** @return Builder<UtilityReading> */
    private function visibleUtilityReadings(User $actor): Builder
    {
        $meterIds = $this->visibleResources($actor, UtilityMeter::class, 'utility_meters', UtilityMeter::query())->select('utility_meters.id');
        $readingType = (new UtilityReading)->getMorphClass();

        return UtilityReading::query()->whereIn('utility_meter_id', $meterIds)->where(function (Builder $query) use ($actor, $readingType): void {
            $query->where('is_private', false)->orWhere('owner_user_id', $actor->id)->orWhereExists(function (QueryBuilder $permissions) use ($actor, $readingType): void {
                $permissions->selectRaw('1')->from('resource_user_permissions')
                    ->whereColumn('resource_user_permissions.resource_id', 'utility_readings.id')
                    ->where('resource_user_permissions.resource_type', $readingType)
                    ->where('resource_user_permissions.user_id', $actor->id)
                    ->where('resource_user_permissions.capability', ModuleCapability::View->value);
            });
        });
    }

    private function visibleVehicleCosts(User $actor): QueryBuilder
    {
        $vehicleIds = $this->visibleResources($actor, Vehicle::class, 'vehicles', Vehicle::query())->select('vehicles.id');
        $costType = (new VehicleCost)->getMorphClass();

        return DB::table('vehicle_costs')->whereIn('vehicle_id', $vehicleIds)->where(function (QueryBuilder $query) use ($actor, $costType): void {
            $query->where('is_private', false)->orWhere('owner_user_id', $actor->id)->orWhereExists(function (QueryBuilder $permissions) use ($actor, $costType): void {
                $permissions->selectRaw('1')->from('resource_user_permissions')
                    ->whereColumn('resource_user_permissions.resource_id', 'vehicle_costs.id')
                    ->where('resource_user_permissions.resource_type', $costType)
                    ->where('resource_user_permissions.user_id', $actor->id)
                    ->where('resource_user_permissions.capability', ModuleCapability::View->value);
            });
        });
    }

    /** @return array<string, string> */
    private function vehicleCostsByCurrency(QueryBuilder $costs, CarbonImmutable $start, CarbonImmutable $end): array
    {
        return $costs->whereBetween('period_start', [$start->toDateString(), $end->toDateString()])
            ->selectRaw('currency, SUM(amount) AS total')->groupBy('currency')->pluck('total', 'currency')->map(static fn ($value): string => (string) $value)->all();
    }

    /** @param array<string, array<string, string>> $daily
     * @return array<string, string>
     */
    private function sumDailyByLabel(array $daily, int $scale): array
    {
        $totals = [];
        foreach ($daily as $label => $values) {
            $total = BigDecimal::zero();
            foreach ($values as $value) {
                $total = $total->plus($value);
            }
            $totals[$label] = $total->toScale($scale)->__toString();
        }

        return $totals;
    }

    /** @param array<string, string> $current
     * @param  array<string, string>  $previous
     * @return list<array{label: string, current: string, previous: string, delta: string, percent_delta: float|null}>
     */
    private function compareBreakdowns(array $current, array $previous, int $scale): array
    {
        $labels = array_unique([...array_keys($current), ...array_keys($previous)]);
        sort($labels);

        return array_map(function (string $label) use ($current, $previous, $scale): array {
            $now = BigDecimal::of($current[$label] ?? '0')->toScale($scale);
            $before = BigDecimal::of($previous[$label] ?? '0')->toScale($scale);
            $delta = $now->minus($before)->toScale($scale);

            return ['label' => $label, 'current' => $now->__toString(), 'previous' => $before->__toString(), 'delta' => $delta->__toString(), 'percent_delta' => $before->isZero() ? null : (float) $delta->dividedBy($before->abs(), 8, RoundingMode::HalfUp)->multipliedBy(100)->__toString()];
        }, $labels);
    }

    /** @return array{current: int|float, previous: int|float, delta: int|float, percent_delta: float|null} */
    private function comparison(int|float $current, int|float $previous): array
    {
        $delta = $current - $previous;

        return ['current' => $current, 'previous' => $previous, 'delta' => $delta, 'percent_delta' => $previous == 0 ? null : ($delta / abs($previous)) * 100];
    }

    /** @param array{metric_key: string, title?: string|null, range_key: string, chart_type: string} $data
     * @return array<string, mixed>
     */
    public function createWidget(User $actor, array $data): array
    {
        $this->access->authorize($actor, 'analytics', ModuleCapability::Create);
        $metric = self::METRICS[$data['metric_key']];

        if (! $this->canViewSource($actor, $metric['source_module'])) {
            throw new AuthorizationException('The source module is unavailable to this member.');
        }

        $widget = DB::transaction(function () use ($actor, $data, $metric): AnalyticsWidget {
            User::query()->whereKey($actor->id)->lockForUpdate()->firstOrFail();
            $widgets = AnalyticsWidget::query()->where('user_id', $actor->id);

            if ($widgets->count() >= self::MAX_WIDGETS) {
                throw ValidationException::withMessages(['widgets' => 'A dashboard can contain up to 12 widgets.']);
            }

            return AnalyticsWidget::query()->create([
                'user_id' => $actor->id,
                'metric_key' => $data['metric_key'],
                'title' => trim((string) ($data['title'] ?? '')) ?: $metric['label'],
                'range_key' => $data['range_key'],
                'chart_type' => $data['chart_type'],
                'measure_key' => $data['measure_key'] ?? 'change',
                'group_key' => $data['group_key'] ?? 'unit',
                'position' => ((int) $widgets->max('position')) + 1,
                'version' => 1,
            ]);
        }, 3);

        return $this->presentWidget($widget);
    }

    /** @param array{expected_version: int, title: string, range_key: string, chart_type: string} $data
     * @return array<string, mixed>
     */
    public function updateWidget(User $actor, int $widgetId, array $data): array
    {
        $this->access->authorize($actor, 'analytics', ModuleCapability::Edit);

        return DB::transaction(function () use ($actor, $widgetId, $data): array {
            $widget = AnalyticsWidget::query()
                ->where('user_id', $actor->id)
                ->whereKey($widgetId)
                ->lockForUpdate()
                ->firstOrFail();

            if ($widget->version !== (int) $data['expected_version']) {
                throw new HttpResponseException(response()->json(['message' => 'This widget changed elsewhere. Reload the dashboard and try again.'], 409));
            }

            $widget->forceFill([
                'title' => trim($data['title']),
                'range_key' => $data['range_key'],
                'chart_type' => $data['chart_type'],
                'measure_key' => $data['measure_key'] ?? $widget->measure_key,
                'group_key' => $data['group_key'] ?? $widget->group_key,
                'version' => $widget->version + 1,
            ])->save();

            return $this->presentWidget($widget->fresh());
        }, 3);
    }

    public function deleteWidget(User $actor, int $widgetId): void
    {
        $this->access->authorize($actor, 'analytics', ModuleCapability::Edit);
        AnalyticsWidget::query()->where('user_id', $actor->id)->whereKey($widgetId)->firstOrFail()->delete();
    }

    /** @return array<string, mixed> */
    private function aggregate(User $actor, string $metricKey, string $measureKey = 'change', string $groupKey = 'unit'): array
    {
        $metric = self::METRICS[$metricKey];
        $this->access->authorize($actor, $metric['source_module'], ModuleCapability::View);
        [$start, $end] = $this->bounds('12m');

        return match ($metricKey) {
            'utilities.consumption' => $this->utilityConsumption($actor, $start, $end, $measureKey, $groupKey),
            'vehicles.distance' => $this->vehicleDistance($actor, $start, $end, $measureKey, $groupKey),
        };
    }

    /** @return array<string, array<string, string>> */
    private function utilityConsumption(User $actor, string $start, string $end, string $measureKey, string $groupKey): array
    {
        $meters = $this->visibleResources($actor, UtilityMeter::class, 'utility_meters', UtilityMeter::query())
            ->orderBy('id')->get(['id', 'name', 'unit'])->keyBy('id');

        if ($meters->isEmpty()) {
            return [];
        }

        $morphType = (new UtilityReading)->getMorphClass();
        $rows = DB::table('utility_readings')
            ->whereIn('utility_meter_id', $meters->keys())
            ->where(function (QueryBuilder $query) use ($start, $end, $measureKey): void {
                $query->whereBetween('reading_date', [$start, $end])
                    ->orWhereRaw('utility_readings.reading_date = (SELECT MAX(prior.reading_date) FROM utility_readings AS prior WHERE prior.utility_meter_id = utility_readings.utility_meter_id AND prior.reading_date < ?)', [$start]);
                if ($measureKey === 'change') {
                    $query->orWhereRaw('utility_readings.reading_date = (SELECT MIN(next_reading.reading_date) FROM utility_readings AS next_reading WHERE next_reading.utility_meter_id = utility_readings.utility_meter_id AND next_reading.reading_date > ?)', [$end]);
                }
            })
            ->select(['id', 'utility_meter_id', 'reading_date'])
            ->selectRaw('CASE WHEN utility_readings.is_private = ? OR utility_readings.owner_user_id = ? OR EXISTS (SELECT 1 FROM resource_user_permissions WHERE resource_user_permissions.resource_type = ? AND resource_user_permissions.resource_id = utility_readings.id AND resource_user_permissions.user_id = ? AND resource_user_permissions.capability = ?) THEN utility_readings.value ELSE NULL END AS visible_value', [false, $actor->id, $morphType, $actor->id, ModuleCapability::View->value])
            ->orderBy('utility_meter_id')->orderBy('reading_date')->orderBy('id')->get();
        $previous = [];
        $daily = [];
        $intervals = [];

        foreach ($rows as $row) {
            if ($row->visible_value === null) {
                unset($previous[$row->utility_meter_id]);

                continue;
            }

            $value = (string) $row->visible_value;
            $meterId = (int) $row->utility_meter_id;

            if ($measureKey === 'change' && $row->reading_date >= $start && isset($previous[$meterId])) {
                $intervals[] = [
                    'label' => $groupKey === 'record'
                        ? (string) $meters[$meterId]->getAttribute('name')
                        : (string) $meters[$meterId]->getAttribute('unit'),
                    'start_date' => $previous[$meterId]['date'],
                    'end_date' => $row->reading_date,
                    'consumption' => BigDecimal::of($value)->minus($previous[$meterId]['value'])->toScale(6)->__toString(),
                ];
            } elseif ($measureKey === 'value' && $row->reading_date >= $start && $row->reading_date <= $end) {
                $label = $groupKey === 'record' ? (string) $meters[$meterId]->name : (string) $meters[$meterId]->unit;
                $this->addDecimal($daily, $label, $row->reading_date, $value, 6);
            }

            $previous[$meterId] = ['value' => $value, 'date' => $row->reading_date];
        }

        if ($measureKey === 'change') {
            foreach ($intervals as $interval) {
                $spread = $this->calendarConsumption->spreadByDay([$interval], $start, CarbonImmutable::parse($end)->addDay()->toDateString());
                foreach ($spread as $date => $amount) {
                    $this->addDecimal($daily, $interval['label'], $date, $amount, 6);
                }
            }
        }

        return $daily;
    }

    /** @return array<string, array<string, string>> */
    private function vehicleDistance(User $actor, string $start, string $end, string $measureKey, string $groupKey): array
    {
        $vehicles = $this->visibleResources($actor, Vehicle::class, 'vehicles', Vehicle::query())
            ->orderBy('id')->get(['id', 'name', 'odometer_unit'])->keyBy('id');

        if ($vehicles->isEmpty()) {
            return [];
        }

        $daily = [];

        foreach ($vehicles as $vehicle) {
            $vehicleId = (int) $vehicle->getAttribute('id');
            $previous = null;

            foreach ($this->vehicles->mileageTimeline($actor, $vehicleId, $start, $end) as $row) {
                if ($row['value'] === null) {
                    $previous = null;

                    continue;
                }

                $value = $row['value'];
                if ($row['date'] >= $start && ($measureKey === 'value' || $previous !== null)) {
                    $amount = $measureKey === 'value' ? $value : BigDecimal::of($value)->minus($previous)->toScale(3)->__toString();
                    $label = $groupKey === 'record' ? (string) $vehicle->name : (string) $vehicle->odometer_unit;
                    $this->addDecimal($daily, $label, $row['date'], $amount, 3);
                }

                $previous = $value;
            }
        }

        return $daily;
    }

    /** @param class-string<Model> $modelClass */
    private function visibleResources(User $actor, string $modelClass, string $table, Builder $query): Builder
    {
        $morphType = (new $modelClass)->getMorphClass();

        return $query->where(function (Builder $visible) use ($actor, $morphType, $table): void {
            $visible->where('is_private', false)
                ->orWhere('owner_user_id', $actor->id)
                ->orWhereExists(function (QueryBuilder $permissions) use ($actor, $morphType, $table): void {
                    $permissions->selectRaw('1')
                        ->from('resource_user_permissions')
                        ->whereColumn('resource_user_permissions.resource_id', $table.'.id')
                        ->where('resource_user_permissions.resource_type', $morphType)
                        ->where('resource_user_permissions.user_id', $actor->id)
                        ->where('resource_user_permissions.capability', ModuleCapability::View->value);
                });
        });
    }

    /** @param array<string, array<string, string>> $totals */
    private function addDecimal(array &$totals, string $unit, string $period, string $amount, int $scale): void
    {
        $totals[$unit][$period] = isset($totals[$unit][$period])
            ? BigDecimal::of($totals[$unit][$period])->plus($amount)->toScale($scale)->__toString()
            : BigDecimal::of($amount)->toScale($scale)->__toString();
    }

    /** @param array<string, array<string, string>> $daily
     * @return list<array{label: string, unit: string, values: list<string>, total: string}>
     */
    private function renderSeries(array $daily, string $range, int $scale): array
    {
        $periods = $this->periods($range);
        [$start, $end] = $this->bounds($range);
        $series = [];

        foreach ($daily as $unit => $values) {
            $rolled = array_fill_keys($periods, BigDecimal::zero()->toScale($scale)->__toString());

            foreach ($values as $day => $value) {
                $date = CarbonImmutable::parse($day);
                if ($date->format('Y-m-d') < $start || $date->format('Y-m-d') > $end) {
                    continue;
                }

                $bucket = $this->bucketKey($date, $range);

                if (array_key_exists($bucket, $rolled)) {
                    $rolled[$bucket] = BigDecimal::of($rolled[$bucket])->plus($value)->toScale($scale)->__toString();
                }
            }

            $total = BigDecimal::zero()->toScale($scale);
            foreach ($rolled as $value) {
                $total = $total->plus($value);
            }

            $series[] = ['label' => (string) $unit, 'unit' => (string) $unit, 'values' => array_values($rolled), 'total' => $total->__toString()];
        }

        usort($series, fn (array $left, array $right): int => strcmp($left['label'], $right['label']));

        return $series;
    }

    /** @return list<string> */
    private function periods(string $range): array
    {
        [$start, $end] = $this->bounds($range);
        $from = CarbonImmutable::parse($start);
        $to = CarbonImmutable::parse($end);

        if ($range === '90d') {
            $from = $from->startOfWeek();
            $to = $to->startOfWeek();
            $step = 'week';
        } elseif ($range === '12m') {
            $from = $from->startOfMonth();
            $to = $to->startOfMonth();
            $step = 'month';
        } else {
            $step = 'day';
        }

        $periods = [];
        for ($cursor = $from; $cursor <= $to; $cursor = match ($step) {
            'week' => $cursor->addWeek(),
            'month' => $cursor->addMonth(),
            default => $cursor->addDay(),
        }) {
            $periods[] = $range === '12m' ? $cursor->format('Y-m') : $cursor->format('Y-m-d');
        }

        return $periods;
    }

    /** @return array{string, string} */
    private function bounds(string $range): array
    {
        $today = CarbonImmutable::today();

        return match ($range) {
            '90d' => [$today->subDays(89)->format('Y-m-d'), $today->format('Y-m-d')],
            '12m' => [$today->startOfMonth()->subMonths(11)->format('Y-m-d'), $today->format('Y-m-d')],
            default => [$today->subDays(29)->format('Y-m-d'), $today->format('Y-m-d')],
        };
    }

    private function bucketKey(CarbonImmutable $date, string $range): string
    {
        return match ($range) {
            '90d' => $date->startOfWeek()->format('Y-m-d'),
            '12m' => $date->startOfMonth()->format('Y-m'),
            default => $date->format('Y-m-d'),
        };
    }

    private function canViewSource(User $actor, string $module): bool
    {
        if (! $this->states->isEnabled($module)) {
            return false;
        }

        try {
            $this->access->authorize($actor, $module, ModuleCapability::View);

            return true;
        } catch (AuthorizationException|ModuleDisabled|ModuleNotFound) {
            return false;
        }
    }

    /** @return array<string, mixed> */
    private function presentWidget(AnalyticsWidget $widget): array
    {
        return [
            'id' => (int) $widget->id,
            'metric_key' => $widget->metric_key,
            'title' => $widget->title,
            'range_key' => $widget->range_key,
            'chart_type' => $widget->chart_type,
            'measure_key' => $widget->measure_key,
            'group_key' => $widget->group_key,
            'position' => (int) $widget->position,
            'version' => (int) $widget->version,
        ];
    }
}
