<?php

namespace App\Services\Vehicles;

use App\Enums\ModuleCapability;
use App\Models\User;
use App\Models\Vehicle;
use App\Models\VehicleCost;
use App\Models\VehicleInsurancePolicy;
use App\Models\VehicleMaintenanceRecord;
use App\Models\VehicleOdometerReading;
use App\Services\Modules\ModuleAccessService;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Throwable;

class VehicleService
{
    private const MODULE = 'vehicles';

    public function __construct(private readonly ModuleAccessService $access) {}

    /** @return list<array<string, mixed>> */
    public function index(User $actor): array
    {
        $this->access->authorize($actor, self::MODULE, ModuleCapability::View);

        return $this->visibleVehicles($actor, ModuleCapability::View)
            ->orderBy('name')
            ->orderBy('id')
            ->get()
            ->filter(fn (Vehicle $vehicle): bool => $this->canAccess($actor, ModuleCapability::View, $vehicle))
            ->map(fn (Vehicle $vehicle): array => $this->presentVehicle($vehicle))
            ->values()
            ->all();
    }

    /**
     * The vehicle list with the newest mileage and the next service date the actor may see.
     *
     * @return list<array<string, mixed>>
     */
    public function indexWithStatus(User $actor): array
    {
        $this->access->authorize($actor, self::MODULE, ModuleCapability::View);

        $vehicles = [];

        foreach ($this->visibleVehicles($actor, ModuleCapability::View)->orderBy('name')->orderBy('id')->get() as $vehicle) {
            if (! ($vehicle instanceof Vehicle) || ! $this->canAccess($actor, ModuleCapability::View, $vehicle)) {
                continue;
            }

            $odometer = $this->latestOdometer($actor, $vehicle);
            $nextServiceOn = $this->visibleResources($actor, VehicleMaintenanceRecord::class, 'vehicle_maintenance_records', ModuleCapability::View, VehicleMaintenanceRecord::query()->where('vehicle_id', $vehicle->id))
                ->whereDate('next_due_on', '>=', CarbonImmutable::today())
                ->min('next_due_on');
            $vehicles[] = [
                ...$this->presentVehicle($vehicle),
                'latest_odometer' => $odometer === null ? null : ['value' => $odometer['value'], 'date' => $odometer['date']],
                'next_service_on' => is_string($nextServiceOn) ? CarbonImmutable::parse($nextServiceOn)->format('Y-m-d') : null,
            ];
        }

        return $vehicles;
    }

    /** @return array<string, mixed> */
    public function costSummary(User $actor, int $vehicleId, int $year): array
    {
        $vehicle = $this->findVisibleVehicle($actor, $vehicleId, ModuleCapability::View);

        return $this->vehicleCostSummary($actor, $vehicle, $year);
    }

    /** @return array{year: int, vehicles: list<array<string, mixed>>} */
    public function costComparison(User $actor, int $year): array
    {
        $this->access->authorize($actor, self::MODULE, ModuleCapability::View);
        $vehicles = $this->visibleVehicles($actor, ModuleCapability::View)
            ->orderBy('name')->orderBy('id')->get()
            ->filter(fn (Vehicle $vehicle): bool => $this->canAccess($actor, ModuleCapability::View, $vehicle))
            ->map(fn (Vehicle $vehicle): array => $this->vehicleCostSummary($actor, $vehicle, $year))
            ->values()->all();

        return ['year' => $year, 'vehicles' => $vehicles];
    }

    /** @return array<string, mixed> */
    private function vehicleCostSummary(User $actor, Vehicle $vehicle, int $year): array
    {
        $start = sprintf('%04d-01-01', $year);
        $end = sprintf('%04d-12-31', $year);
        /** @var list<array{date: string, value: string}> $points */
        $points = [];
        foreach ($this->mileageTimeline($actor, (int) $vehicle->id, $start, $end) as $point) {
            if ($point['value'] !== null && $point['date'] >= $start && $point['date'] <= $end) {
                $points[] = ['date' => $point['date'], 'value' => $point['value']];
            }
        }
        usort($points, static fn (array $a, array $b): int => $a['date'] <=> $b['date'] ?: VehicleDecimalValue::compareDistance($a['value'], $b['value']));
        $distance = null;
        if (count($points) >= 2) {
            $distance = BigDecimal::of($points[count($points) - 1]['value'])
                ->minus($points[0]['value'])->toScale(3, RoundingMode::HalfUp);
            if ($distance->isNegative()) {
                $distance = null;
            }
        }
        $unavailableReason = $distance === null ? 'distance_unknown' : ($distance->isZero() ? 'zero_distance' : null);
        /** @var array<string, array{fuel: BigDecimal, charging: BigDecimal, insurance: BigDecimal, maintenance: BigDecimal, other: BigDecimal}> $groups */
        $groups = [];
        $costs = $this->visibleResources($actor, VehicleCost::class, 'vehicle_costs', ModuleCapability::View, $vehicle->costs()->getQuery())->get();

        foreach ($costs as $cost) {
            if (! $cost instanceof VehicleCost) {
                continue;
            }
            $amount = $this->costAmountForYear($cost, $year);
            if ($amount->isZero()) {
                continue;
            }
            $currency = (string) $cost->currency;
            $category = match ($cost->category) {
                'fuel' => 'fuel', 'charging' => 'charging', 'insurance' => 'insurance', 'maintenance' => 'maintenance', default => 'other',
            };
            $groups[$currency] ??= ['fuel' => BigDecimal::zero(), 'charging' => BigDecimal::zero(), 'insurance' => BigDecimal::zero(), 'maintenance' => BigDecimal::zero(), 'other' => BigDecimal::zero()];
            $groups[$currency][$category] = $groups[$currency][$category]->plus($amount);
        }

        ksort($groups);
        $currencies = [];
        foreach ($groups as $currency => $categories) {
            $total = array_reduce($categories, static fn (BigDecimal $sum, BigDecimal $amount): BigDecimal => $sum->plus($amount), BigDecimal::zero())->toScale(2, RoundingMode::HalfUp);
            $currencies[] = [
                'currency' => $currency,
                'categories' => array_map(static fn (BigDecimal $amount): string => $amount->toScale(2, RoundingMode::HalfUp)->__toString(), $categories),
                'total' => $total->__toString(),
                'monthly_average' => $total->dividedBy(12, 2, RoundingMode::HalfUp)->__toString(),
                'cost_per_km' => $unavailableReason === null ? $total->dividedBy((string) $distance, 6, RoundingMode::HalfUp)->__toString() : null,
            ];
        }

        return [
            'vehicle' => $this->presentVehicle($vehicle), 'year' => $year, 'distance' => $distance?->__toString(),
            'distance_unit' => $vehicle->odometer_unit, 'unavailable_reason' => $unavailableReason, 'currencies' => $currencies,
        ];
    }

    private function costAmountForYear(VehicleCost $cost, int $year): BigDecimal
    {
        $yearStart = CarbonImmutable::create($year, 1, 1)->startOfDay();
        $yearEnd = $yearStart->endOfYear();
        $start = CarbonImmutable::parse($cost->period_start)->startOfDay();
        $end = $cost->period_end === null ? null : CarbonImmutable::parse($cost->period_end)->startOfDay();
        if ($cost->period === 'once') {
            return $start >= $yearStart && $start <= $yearEnd ? BigDecimal::of((string) $cost->amount) : BigDecimal::zero();
        }

        $months = match ($cost->period) {
            'monthly' => 1, 'quarterly' => 3, 'yearly' => 12, default => 0
        };
        if ($months === 0 || $start > $yearEnd || ($end !== null && $end < $yearStart)) {
            return BigDecimal::zero();
        }

        $total = BigDecimal::zero();
        for ($cycle = 0; ; $cycle++) {
            $cursor = $start->addMonthsNoOverflow($months * $cycle);
            if ($cursor > $yearEnd || ($end !== null && $cursor > $end)) {
                break;
            }
            $cycleEnd = $start->addMonthsNoOverflow($months * ($cycle + 1))->subDay();
            $overlapStart = $cursor > $yearStart ? $cursor : $yearStart;
            $overlapEnd = $cycleEnd < $yearEnd ? $cycleEnd : $yearEnd;
            if ($end !== null && $overlapEnd > $end) {
                $overlapEnd = $end;
            }
            if ($overlapStart <= $overlapEnd) {
                $overlapDays = (int) $overlapStart->diffInDays($overlapEnd) + 1;
                $cycleDays = (int) $cursor->diffInDays($cycleEnd) + 1;
                $total = $total->plus(BigDecimal::of((string) $cost->amount)->multipliedBy($overlapDays)->dividedBy($cycleDays, 8, RoundingMode::HalfUp));
            }
        }

        return $total->toScale(8, RoundingMode::HalfUp);
    }

    /** @return list<array{id: int, vehicle_id: int, vehicle_name: string, reading_date: string, value: string, unit: string, source: string}> */
    public function latestOdometerReadings(User $actor, int $limit = 8): array
    {
        $this->access->authorize($actor, self::MODULE, ModuleCapability::View);
        $readings = [];

        foreach ($this->visibleVehicles($actor, ModuleCapability::View)->orderBy('name')->orderBy('id')->get() as $vehicle) {
            if (! ($vehicle instanceof Vehicle) || ! $this->canAccess($actor, ModuleCapability::View, $vehicle)) {
                continue;
            }

            $latest = $this->latestOdometer($actor, $vehicle);
            if ($latest === null) {
                continue;
            }

            $readings[] = [
                'id' => $latest['id'],
                'vehicle_id' => (int) $vehicle->id,
                'vehicle_name' => (string) $vehicle->name,
                'reading_date' => $latest['date'],
                'value' => $latest['value'],
                'unit' => (string) $vehicle->odometer_unit,
                'source' => $latest['source'],
            ];
        }

        usort($readings, fn (array $a, array $b): int => $b['reading_date'] <=> $a['reading_date'] ?: $b['vehicle_id'] <=> $a['vehicle_id']);

        return array_slice($readings, 0, max(1, min($limit, 20)));
    }

    /** @return list<array{date: string, value: ?string}> */
    public function mileageTimeline(User $actor, int $vehicleId, string $start, string $end): array
    {
        $vehicle = $this->findVisibleVehicle($actor, $vehicleId, ModuleCapability::View);
        $sources = [
            [VehicleOdometerReading::class, 'vehicle_odometer_readings', 'reading_date', 'value', VehicleOdometerReading::query()->where('vehicle_id', $vehicle->id)],
            [VehicleMaintenanceRecord::class, 'vehicle_maintenance_records', 'occurred_on', 'odometer_value', VehicleMaintenanceRecord::query()->where('vehicle_id', $vehicle->id)->whereNotNull('odometer_value')],
            [VehicleCost::class, 'vehicle_costs', 'period_start', 'fuel_odometer_value', VehicleCost::query()->where('vehicle_id', $vehicle->id)->whereNotNull('fuel_odometer_value')],
            [VehicleCost::class, 'vehicle_costs', 'period_start', 'charging_odometer_value', VehicleCost::query()->where('vehicle_id', $vehicle->id)->whereNotNull('charging_odometer_value')],
        ];
        $points = [];

        foreach ($sources as [$model, $table, $dateColumn, $valueColumn, $query]) {
            $morphType = (new $model)->getMorphClass();
            $rows = $this->visibleTimelineRows($actor, $table, $dateColumn, $valueColumn, $start, $end, $query, $morphType);
            foreach ($rows as $row) {
                $points[] = [
                    'date' => CarbonImmutable::parse($row->getAttribute('reading_date'))->format('Y-m-d'),
                    'value' => $row->getAttribute('visible_value') === null ? null : (string) $row->getAttribute('visible_value'),
                ];
            }
        }

        usort($points, fn (array $a, array $b): int => $a['date'] <=> $b['date']);

        return $points;
    }

    /** @param array<string, mixed> $data
     * @return array<string, mixed>
     */
    public function create(User $actor, array $data): array
    {
        $isPrivate = $data['visibility'] === 'private';
        $capability = $isPrivate ? ModuleCapability::Create : ModuleCapability::Manage;
        $vehicle = DB::transaction(function () use ($actor, $data, $isPrivate, $capability): Vehicle {
            if (! $isPrivate) {
                $activeAdmin = User::query()
                    ->whereKey($actor->id)
                    ->where('is_admin', true)
                    ->where('is_active', true)
                    ->lockForUpdate()
                    ->first();

                if (! $activeAdmin instanceof User) {
                    throw new AuthorizationException('Only an active household administrator can create a shared vehicle.');
                }
            }

            $this->access->authorize($actor, self::MODULE, $capability);
            $vehicle = Vehicle::query()->create([
                'owner_user_id' => $isPrivate ? $actor->id : null,
                'created_by_user_id' => $actor->id,
                'name' => trim($data['name']),
                'make' => trim($data['make']),
                'model' => trim($data['model']),
                'model_year' => $data['model_year'] ?? null,
                'fuel_type' => $data['fuel_type'],
                'odometer_unit' => $data['odometer_unit'],
                'description' => $this->nullableTrim($data['description'] ?? null),
                'is_private' => $isPrivate,
            ]);
            $this->access->authorize($actor, self::MODULE, $capability, $vehicle);

            return $vehicle;
        }, 3);

        return $this->presentVehicle($vehicle);
    }

    /** @return array{vehicle: array<string, mixed>, distance_trend: array{unit: string, months: list<array{period: string, distance: string}>, average_monthly_distance: string, projection: list<array{period: string, distance: string}>, has_data: bool}, odometer_readings: list<array<string, mixed>>, has_more_odometer_readings: bool, maintenance_records: list<array<string, mixed>>, has_more_maintenance_records: bool, insurance_policies: list<array<string, mixed>>, has_more_insurance_policies: bool, costs: list<array<string, mixed>>, has_more_costs: bool} */
    public function show(User $actor, int $vehicleId): array
    {
        $vehicle = $this->findVisibleVehicle($actor, $vehicleId, ModuleCapability::View);
        $odometerHistory = $this->odometerHistory($actor, $vehicleId, 5);
        $latestOdometer = $this->latestOdometer($actor, $vehicle);

        return [
            'vehicle' => $this->presentVehicle($vehicle),
            'distance_trend' => $this->monthlyDistanceTrend($actor, $vehicle),
            ...$odometerHistory,
            'latest_odometer' => $latestOdometer === null ? null : [
                'value' => $latestOdometer['value'],
                'date' => $latestOdometer['date'],
                'source' => $latestOdometer['source'],
            ],
            'active_insurance_count' => $this->visibleResources(
                $actor,
                VehicleInsurancePolicy::class,
                'vehicle_insurance_policies',
                ModuleCapability::View,
                $vehicle->insurancePolicies()->getQuery(),
            )->whereDate('valid_from', '<=', CarbonImmutable::today())
                ->whereDate('valid_until', '>=', CarbonImmutable::today())
                ->count(),
            ...$this->recordHistoryPage($actor, $vehicle, 'maintenance'),
            ...$this->recordHistoryPage($actor, $vehicle, 'insurance'),
            ...$this->recordHistoryPage($actor, $vehicle, 'costs'),
        ];
    }

    /**
     * Newest mileage the actor may see across odometer readings, service records and fuel costs.
     *
     * @return array{id: int, value: string, date: string, source: string}|null
     */
    private function latestOdometer(User $actor, Vehicle $vehicle): ?array
    {
        $sources = [
            'odometer' => [VehicleOdometerReading::class, 'vehicle_odometer_readings', 'reading_date', 'value', $vehicle->odometerReadings()->getQuery()],
            'maintenance' => [VehicleMaintenanceRecord::class, 'vehicle_maintenance_records', 'occurred_on', 'odometer_value', $vehicle->maintenanceRecords()->getQuery()->whereNotNull('odometer_value')],
            'fuel' => [VehicleCost::class, 'vehicle_costs', 'period_start', 'fuel_odometer_value', $vehicle->costs()->getQuery()->whereNotNull('fuel_odometer_value')],
            'charging' => [VehicleCost::class, 'vehicle_costs', 'period_start', 'charging_odometer_value', $vehicle->costs()->getQuery()->whereNotNull('charging_odometer_value')],
        ];
        $latest = null;

        foreach ($sources as $source => [$model, $table, $dateColumn, $valueColumn, $query]) {
            $row = $this->visibleResources($actor, $model, $table, ModuleCapability::View, $query)
                ->orderByDesc($dateColumn)->orderByDesc($valueColumn)->first(['id', $dateColumn, $valueColumn]);
            if ($row === null) {
                continue;
            }

            $date = CarbonImmutable::parse($row->{$dateColumn})->format('Y-m-d');
            $value = (string) $row->{$valueColumn};
            if ($latest === null || $date > $latest['date'] || ($date === $latest['date'] && VehicleDecimalValue::compareDistance($value, $latest['value']) > 0)) {
                $latest = ['id' => (int) $row->getAttribute('id'), 'value' => $value, 'date' => $date, 'source' => $source];
            }
        }

        return $latest;
    }

    /**
     * Mileage the actor may see on fuel costs and service records, shown read-only beside odometer readings.
     *
     * @return list<array{source: string, id: int, date: string, value: string}>
     */
    private function mileageFromOtherRecords(User $actor, Vehicle $vehicle, ?string $from = null, ?string $before = null, ?string $to = null): array
    {
        $sources = [
            'maintenance' => [VehicleMaintenanceRecord::class, 'vehicle_maintenance_records', 'occurred_on', 'odometer_value', $vehicle->maintenanceRecords()->getQuery()],
            'fuel' => [VehicleCost::class, 'vehicle_costs', 'period_start', 'fuel_odometer_value', $vehicle->costs()->getQuery()],
            'charging' => [VehicleCost::class, 'vehicle_costs', 'period_start', 'charging_odometer_value', $vehicle->costs()->getQuery()],
        ];
        $entries = [];

        foreach ($sources as $source => [$model, $table, $dateColumn, $valueColumn, $query]) {
            $query = $this->visibleResources($actor, $model, $table, ModuleCapability::View, $query->whereNotNull($valueColumn));
            if ($from !== null) {
                $query->whereDate($dateColumn, '>=', $from);
            }
            if ($before !== null) {
                $query->whereDate($dateColumn, '<', $before);
            }
            if ($to !== null) {
                $query->whereDate($dateColumn, '<=', $to);
            }

            foreach ($query->get() as $record) {
                $entries[] = [
                    'source' => $source,
                    'id' => (int) $record->id,
                    'date' => CarbonImmutable::parse($record->{$dateColumn})->format('Y-m-d'),
                    'value' => (string) $record->{$valueColumn},
                ];
            }
        }

        return $entries;
    }

    /** @return array{unit: string, months: list<array{period: string, distance: string}>, average_monthly_distance: string, projection: list<array{period: string, distance: string}>, has_data: bool} */
    private function monthlyDistanceTrend(User $actor, Vehicle $vehicle): array
    {
        $today = CarbonImmutable::today();
        $firstMonth = $today->startOfMonth()->subMonths(11);
        $start = $firstMonth->format('Y-m-d');
        $end = $today->format('Y-m-d');
        $zero = BigDecimal::zero()->toScale(3)->__toString();
        $monthlyTotals = [];

        for ($month = $firstMonth; $month <= $today->startOfMonth(); $month = $month->addMonth()) {
            $monthlyTotals[$month->format('Y-m')] = $zero;
        }

        $previous = null;
        $hasData = false;
        $points = $this->mileageTimeline($actor, (int) $vehicle->id, $start, $end);

        foreach ($points as $point) {
            if ($point['value'] === null) {
                $previous = null;

                continue;
            }

            $value = $point['value'];
            $readingDate = CarbonImmutable::parse($point['date']);

            if ($previous !== null && $point['date'] >= $start && $point['date'] <= $end) {
                $previousDate = CarbonImmutable::parse($previous['date']);
                $distance = BigDecimal::of($value)->minus($previous['value'])->toScale(3);
                $elapsedDays = (int) $previousDate->diffInDays($readingDate);

                if ($elapsedDays === 0) {
                    $monthKey = $readingDate->format('Y-m');
                    $monthlyTotals[$monthKey] = BigDecimal::of($monthlyTotals[$monthKey])->plus($distance)->toScale(3)->__toString();
                } else {
                    $intervalStart = $previousDate->addDay();
                    if ($intervalStart < $firstMonth) {
                        $intervalStart = $firstMonth;
                    }
                    $coveredDays = (int) $intervalStart->diffInDays($readingDate) + 1;
                    $visibleDistance = $distance->multipliedBy($coveredDays)->dividedBy($elapsedDays, 3, RoundingMode::HalfUp);
                    $remainingDistance = $visibleDistance;

                    for ($month = $intervalStart->startOfMonth(); $month <= $readingDate; $month = $month->addMonth()) {
                        $segmentStart = $month < $intervalStart ? $intervalStart : $month;
                        $monthEnd = $month->endOfMonth();
                        $segmentEnd = $monthEnd < $readingDate ? $monthEnd : $readingDate;
                        $segmentDays = (int) $segmentStart->diffInDays($segmentEnd) + 1;
                        $segmentDistance = $segmentEnd->isSameDay($readingDate)
                            ? $remainingDistance
                            : $visibleDistance->multipliedBy($segmentDays)->dividedBy($coveredDays, 3, RoundingMode::HalfUp);
                        $monthKey = $month->format('Y-m');
                        $monthlyTotals[$monthKey] = BigDecimal::of($monthlyTotals[$monthKey])->plus($segmentDistance)->toScale(3)->__toString();
                        $remainingDistance = $remainingDistance->minus($segmentDistance);
                    }
                }
                $hasData = true;
            }

            $previous = ['date' => $point['date'], 'value' => $value];
        }

        $months = [];
        $total = BigDecimal::zero()->toScale(3);
        foreach ($monthlyTotals as $period => $distance) {
            $months[] = ['period' => $period, 'distance' => $distance];
            $total = $total->plus($distance);
        }

        $average = $total->dividedBy(12, 3, RoundingMode::HalfUp)->__toString();
        $projection = [];
        $nextMonth = $today->startOfMonth()->addMonth();
        for ($offset = 0; $offset < 3; $offset++) {
            $projection[] = [
                'period' => $nextMonth->addMonths($offset)->format('Y-m'),
                'distance' => $average,
            ];
        }

        return [
            'unit' => $vehicle->odometer_unit,
            'months' => $months,
            'average_monthly_distance' => $average,
            'projection' => $projection,
            'has_data' => $hasData,
        ];
    }

    /** @return array<string, mixed> */
    public function recordHistory(
        User $actor,
        int $vehicleId,
        string $type,
        int $limit = 5,
        ?string $beforeDate = null,
        ?int $beforeId = null,
    ): array {
        $vehicle = $this->findVisibleVehicle($actor, $vehicleId, ModuleCapability::View);

        return $this->recordHistoryPage($actor, $vehicle, $type, $limit, $beforeDate, $beforeId);
    }

    /** @return array<string, mixed> */
    private function recordHistoryPage(
        User $actor,
        Vehicle $vehicle,
        string $type,
        int $limit = 5,
        ?string $beforeDate = null,
        ?int $beforeId = null,
    ): array {
        [$model, $table, $dateColumn, $query, $key] = match ($type) {
            'maintenance' => [VehicleMaintenanceRecord::class, 'vehicle_maintenance_records', 'occurred_on', $vehicle->maintenanceRecords()->getQuery(), 'maintenance_records'],
            'insurance' => [VehicleInsurancePolicy::class, 'vehicle_insurance_policies', 'valid_from', $vehicle->insurancePolicies()->getQuery(), 'insurance_policies'],
            'costs' => [VehicleCost::class, 'vehicle_costs', 'period_start', $vehicle->costs()->getQuery(), 'costs'],
            default => throw new \InvalidArgumentException('Unsupported vehicle history type.'),
        };

        $query = $this->visibleResources($actor, $model, $table, ModuleCapability::View, $query);
        if ($beforeDate !== null && $beforeId !== null) {
            $query->where(function (Builder $cursor) use ($dateColumn, $beforeDate, $beforeId): void {
                $cursor->where($dateColumn, '<', $beforeDate)
                    ->orWhere(function (Builder $sameDate) use ($dateColumn, $beforeDate, $beforeId): void {
                        $sameDate->where($dateColumn, $beforeDate)->where('id', '<', $beforeId);
                    });
            });
        }

        $page = $query->orderByDesc($dateColumn)->orderByDesc('id')->limit($limit + 1)->get();
        $hasMore = $page->count() > $limit;
        $records = $page->take($limit);

        return [
            $key => $records->map(fn (Model $record): array => match (true) {
                $record instanceof VehicleMaintenanceRecord => $this->presentMaintenance($actor, $record, $vehicle),
                $record instanceof VehicleInsurancePolicy => $this->presentInsurance($actor, $record, $vehicle),
                $record instanceof VehicleCost => $this->presentCost($actor, $record, $vehicle),
                default => [],
            })->values()->all(),
            'has_more_'.$key => $hasMore,
        ];
    }

    /** @return array{odometer_readings: list<array<string, mixed>>, has_more_odometer_readings: bool} */
    public function odometerHistory(
        User $actor,
        int $vehicleId,
        int $limit = 30,
        ?string $beforeReadingDate = null,
        ?int $beforeId = null,
    ): array {
        $vehicle = $this->findVisibleVehicle($actor, $vehicleId, ModuleCapability::View);
        $query = $this->visibleResources(
            $actor,
            VehicleOdometerReading::class,
            'vehicle_odometer_readings',
            ModuleCapability::View,
            VehicleOdometerReading::query()->where('vehicle_id', $vehicle->id),
        );

        if ($beforeReadingDate !== null && $beforeId !== null) {
            $query->where(function (Builder $cursor) use ($beforeReadingDate, $beforeId): void {
                $cursor->where('reading_date', '<', $beforeReadingDate)
                    ->orWhere(function (Builder $sameDate) use ($beforeReadingDate, $beforeId): void {
                        $sameDate->where('reading_date', $beforeReadingDate)->where('id', '<', $beforeId);
                    });
            });
        }

        $page = $query->withCount('revisions')
            ->orderByDesc('reading_date')
            ->orderByDesc('id')
            ->limit($limit + 1)
            ->get();
        $hasMore = $page->count() > $limit;
        $readings = $page->take($limit)->reverse()->values();
        $presented = [];

        foreach ($readings as $reading) {
            /** @var VehicleOdometerReading $reading */
            $readingDate = CarbonImmutable::parse($reading->reading_date)->format('Y-m-d');
            /** @var VehicleOdometerReading|null $previous */
            $previous = $vehicle->odometerReadings()
                ->where(function (Builder $preceding) use ($reading, $readingDate): void {
                    $preceding->where('reading_date', '<', $readingDate)
                        ->orWhere(function (Builder $sameDate) use ($reading, $readingDate): void {
                            $sameDate->where('reading_date', $readingDate)->where('id', '<', $reading->id);
                        });
                })
                ->orderByDesc('reading_date')
                ->orderByDesc('id')
                ->first();
            if ($previous instanceof VehicleOdometerReading && ! $this->canAccess($actor, ModuleCapability::View, $previous)) {
                $previous = null;
            }

            if ($this->canAccess($actor, ModuleCapability::View, $reading)) {
                $presented[] = $this->presentOdometer($actor, $reading, $vehicle, $previous);
            }
        }

        $presented = array_map(fn (array $item): array => $item + ['source' => 'odometer'], $presented);
        $oldestDate = $presented[0]['reading_date'] ?? null;
        foreach ($this->mileageFromOtherRecords($actor, $vehicle, $hasMore ? $oldestDate : null, $beforeReadingDate) as $entry) {
            $presented[] = [
                'id' => $entry['id'],
                'source' => $entry['source'],
                'reading_date' => $entry['date'],
                'value' => $entry['value'],
                'unit' => $vehicle->odometer_unit,
                'distance_since_previous' => null,
                'days_since_previous' => null,
                'note' => null,
                'revision_count' => 0,
                'can_edit' => false,
                'created_at' => null,
                'updated_at' => null,
            ];
        }
        usort($presented, fn (array $a, array $b): int => $a['reading_date'] <=> $b['reading_date']);

        // The mileage delta runs over the merged timeline; the oldest entry keeps the delta computed from readings.
        for ($i = 1; $i < count($presented); $i++) {
            $prior = $presented[$i - 1];
            $presented[$i]['distance_since_previous'] = $this->subtractDistance((string) $presented[$i]['value'], (string) $prior['value']);
            $presented[$i]['days_since_previous'] = CarbonImmutable::parse($prior['reading_date'])->diffInDays(CarbonImmutable::parse($presented[$i]['reading_date']));
        }

        return ['odometer_readings' => $presented, 'has_more_odometer_readings' => $hasMore];
    }

    /** @param array<string, mixed> $data
     * @return array<string, mixed>
     */
    public function update(User $actor, int $vehicleId, array $data): array
    {
        $this->findVisibleVehicle($actor, $vehicleId, ModuleCapability::Manage);
        $vehicle = DB::transaction(function () use ($actor, $vehicleId, $data): Vehicle {
            $vehicle = Vehicle::query()->whereKey($vehicleId)->lockForUpdate()->firstOrFail();
            $this->access->authorize($actor, self::MODULE, ModuleCapability::Manage, $vehicle);

            if (array_key_exists('odometer_unit', $data)
                && $data['odometer_unit'] !== $vehicle->odometer_unit
                && ($vehicle->odometerReadings()->exists()
                    || $vehicle->maintenanceRecords()->whereNotNull('odometer_value')->exists())) {
                throw ValidationException::withMessages(['odometer_unit' => 'The distance unit cannot change after odometer readings are recorded.']);
            }

            foreach (['name', 'make', 'model', 'fuel_type', 'odometer_unit', 'description'] as $field) {
                if (array_key_exists($field, $data)) {
                    $vehicle->{$field} = $field === 'description' ? $this->nullableTrim($data[$field]) : trim($data[$field]);
                }
            }

            if (array_key_exists('model_year', $data)) {
                $vehicle->model_year = $data['model_year'];
            }

            $vehicle->save();

            return $vehicle->fresh();
        }, 3);

        return $this->presentVehicle($vehicle);
    }

    /** @param array<string, mixed> $data
     * @return array<string, mixed>
     */
    public function addOdometerReading(User $actor, int $vehicleId, array $data): array
    {
        $vehicle = $this->findVisibleVehicle($actor, $vehicleId, ModuleCapability::Create);
        $value = VehicleDecimalValue::distance($data['value']);

        if ($value === null) {
            throw ValidationException::withMessages(['value' => 'Enter a non-negative distance with up to 17 whole and 3 fractional digits.']);
        }

        $reading = DB::transaction(function () use ($actor, $vehicleId, $data, $value): VehicleOdometerReading {
            $vehicle = Vehicle::query()->whereKey($vehicleId)->lockForUpdate()->firstOrFail();
            $this->access->authorize($actor, self::MODULE, ModuleCapability::Create, $vehicle);
            $this->assertOdometerChronology($vehicle, $data['reading_date'], $value);
            $reading = $vehicle->odometerReadings()->create([
                'owner_user_id' => $vehicle->owner_user_id,
                'created_by_user_id' => $actor->id,
                'is_private' => $vehicle->is_private,
                'reading_date' => $data['reading_date'],
                'value' => $value,
                'note' => $this->nullableTrim($data['note'] ?? null),
            ]);
            $this->access->authorize($actor, self::MODULE, ModuleCapability::Create, $reading);

            return $reading;
        }, 3);

        $vehicle->refresh();

        return $this->presentOdometer($actor, $reading, $vehicle, null);
    }

    /** @param array<string, mixed> $data
     * @return array<string, mixed>
     */
    public function correctOdometerReading(User $actor, int $readingId, array $data): array
    {
        $candidate = $this->findVisibleOdometer($actor, $readingId, ModuleCapability::Edit);
        $this->findVisibleVehicle($actor, $candidate->vehicle_id, ModuleCapability::Edit);
        $value = VehicleDecimalValue::distance($data['value']);

        if ($value === null) {
            throw ValidationException::withMessages(['value' => 'Enter a non-negative distance with up to 17 whole and 3 fractional digits.']);
        }

        $corrected = DB::transaction(function () use ($actor, $readingId, $data, $value): VehicleOdometerReading {
            $candidate = VehicleOdometerReading::query()->findOrFail($readingId);
            $vehicle = Vehicle::query()->whereKey($candidate->vehicle_id)->lockForUpdate()->firstOrFail();
            $reading = VehicleOdometerReading::query()->whereKey($readingId)->lockForUpdate()->firstOrFail();
            $this->access->authorize($actor, self::MODULE, ModuleCapability::Edit, $vehicle);
            $this->access->authorize($actor, self::MODULE, ModuleCapability::Edit, $reading);
            $this->assertOdometerChronology($vehicle, $data['reading_date'], $value, $reading->id);
            $note = $this->nullableTrim($data['note'] ?? null);

            if ($reading->reading_date->format('Y-m-d') === $data['reading_date']
                && VehicleDecimalValue::compareDistance((string) $reading->value, $value) === 0
                && $reading->note === $note) {
                throw ValidationException::withMessages(['reason' => 'Change the reading before saving a correction.']);
            }

            $reading->revisions()->create([
                'changed_by_user_id' => $actor->id,
                'old_reading_date' => $reading->reading_date->format('Y-m-d'),
                'new_reading_date' => $data['reading_date'],
                'old_value' => $reading->value,
                'new_value' => $value,
                'old_note' => $reading->note,
                'new_note' => $note,
                'reason' => $this->nullableTrim($data['reason'] ?? null),
            ]);
            $reading->forceFill(['reading_date' => $data['reading_date'], 'value' => $value, 'note' => $note])->save();

            return $reading->fresh()->loadCount('revisions');
        }, 3);

        $vehicle = Vehicle::query()->findOrFail($candidate->vehicle_id);

        return $this->presentOdometer($actor, $corrected, $vehicle, null);
    }

    /** @return list<array<string, mixed>> */
    public function odometerRevisions(User $actor, int $readingId): array
    {
        $reading = $this->findVisibleOdometer($actor, $readingId, ModuleCapability::View);
        $this->findVisibleVehicle($actor, $reading->vehicle_id, ModuleCapability::View);

        return $reading->revisions()->limit(50)->get()->map(fn ($revision): array => [
            'id' => $revision->id,
            'old_reading_date' => $revision->old_reading_date->format('Y-m-d'),
            'new_reading_date' => $revision->new_reading_date->format('Y-m-d'),
            'old_value' => $revision->old_value,
            'new_value' => $revision->new_value,
            'old_note' => $revision->old_note,
            'new_note' => $revision->new_note,
            'reason' => $revision->reason,
            'changed_at' => $revision->created_at?->toISOString(),
        ])->all();
    }

    /** @param array<string, mixed> $data
     * @return array<string, mixed>
     */
    public function addMaintenance(User $actor, int $vehicleId, array $data): array
    {
        $vehicle = $this->findVisibleVehicle($actor, $vehicleId, ModuleCapability::Create);
        $odometerValue = $this->nullableDistance($data['odometer_value'] ?? null);
        $record = DB::transaction(function () use ($actor, $vehicleId, $data, $odometerValue): VehicleMaintenanceRecord {
            $vehicle = Vehicle::query()->whereKey($vehicleId)->lockForUpdate()->firstOrFail();
            $this->access->authorize($actor, self::MODULE, ModuleCapability::Create, $vehicle);
            if ($odometerValue !== null) {
                $this->assertDistanceFitsTimeline($vehicle, $data['occurred_on'], $odometerValue);
            }
            $record = $vehicle->maintenanceRecords()->create([
                'owner_user_id' => $vehicle->owner_user_id,
                'created_by_user_id' => $actor->id,
                'is_private' => $vehicle->is_private,
                'title' => trim($data['title']),
                'service_type' => $data['service_type'],
                'occurred_on' => $data['occurred_on'],
                'next_due_on' => $data['next_due_on'] ?? null,
                'odometer_value' => $odometerValue,
                'note' => $this->nullableTrim($data['note'] ?? null),
            ]);
            $this->access->authorize($actor, self::MODULE, ModuleCapability::Create, $record);

            return $record;
        }, 3);

        $vehicle->refresh();

        return $this->presentMaintenance($actor, $record, $vehicle);
    }

    /** @param array<string, mixed> $data
     * @return array<string, mixed>
     */
    public function addInsurance(User $actor, int $vehicleId, array $data): array
    {
        $vehicle = $this->findVisibleVehicle($actor, $vehicleId, ModuleCapability::Create);
        $policy = DB::transaction(function () use ($actor, $vehicleId, $data): VehicleInsurancePolicy {
            $vehicle = Vehicle::query()->whereKey($vehicleId)->lockForUpdate()->firstOrFail();
            $this->access->authorize($actor, self::MODULE, ModuleCapability::Create, $vehicle);
            $policy = $vehicle->insurancePolicies()->create([
                'owner_user_id' => $vehicle->owner_user_id,
                'created_by_user_id' => $actor->id,
                'is_private' => $vehicle->is_private,
                'provider' => trim($data['provider']),
                'coverage_type' => trim($data['coverage_type']),
                'valid_from' => $data['valid_from'],
                'valid_until' => $data['valid_until'],
                'note' => $this->nullableTrim($data['note'] ?? null),
            ]);
            $this->access->authorize($actor, self::MODULE, ModuleCapability::Create, $policy);

            return $policy;
        }, 3);

        return $this->presentInsurance($actor, $policy, $vehicle);
    }

    /** @param array<string, mixed> $data
     * @return array<string, mixed>
     */
    public function addCost(User $actor, int $vehicleId, array $data): array
    {
        $vehicle = $this->findVisibleVehicle($actor, $vehicleId, ModuleCapability::Create);
        $attributes = $this->costAttributes($data);
        $invoicePath = $this->storeInvoice($data['invoice'] ?? null, $actor);

        try {
            $cost = DB::transaction(function () use ($actor, $vehicleId, $attributes, $data, $invoicePath): VehicleCost {
                $vehicle = Vehicle::query()->whereKey($vehicleId)->lockForUpdate()->firstOrFail();
                $this->access->authorize($actor, self::MODULE, ModuleCapability::Create, $vehicle);
                $this->assertCostPowertrain($vehicle, $attributes['category']);
                $cost = $vehicle->costs()->create([
                    'owner_user_id' => $vehicle->owner_user_id,
                    'created_by_user_id' => $actor->id,
                    'is_private' => $vehicle->is_private,
                    ...$attributes,
                    ...$this->invoiceAttributes($data['invoice'] ?? null, $invoicePath),
                ]);
                $this->access->authorize($actor, self::MODULE, ModuleCapability::Create, $cost);

                return $cost;
            }, 3);
        } catch (Throwable $exception) {
            if ($invoicePath !== null) {
                Storage::disk('local')->delete($invoicePath);
            }
            if ($exception instanceof UniqueConstraintViolationException) {
                throw ValidationException::withMessages(['external_session_id' => 'A charging session with this ID already exists for this vehicle.']);
            }

            throw $exception;
        }

        return $this->presentCost($actor, $cost, $vehicle);
    }

    /** @param array<string, mixed> $data
     * @return array<string, mixed>
     */
    public function updateCost(User $actor, int $costId, array $data): array
    {
        /** @var VehicleCost $candidate */
        $candidate = $this->visibleResources($actor, VehicleCost::class, 'vehicle_costs', ModuleCapability::Edit, VehicleCost::query())
            ->whereKey($costId)
            ->firstOrFail();
        $attributes = $this->costAttributes($data);
        $newInvoicePath = $this->storeInvoice($data['invoice'] ?? null, $actor);
        $oldInvoicePath = null;

        try {
            [$cost, $vehicle, $oldInvoicePath] = DB::transaction(function () use ($actor, $candidate, $costId, $attributes, $data, $newInvoicePath): array {
                $vehicle = Vehicle::query()->whereKey($candidate->vehicle_id)->lockForUpdate()->firstOrFail();
                $cost = VehicleCost::query()->whereKey($costId)->lockForUpdate()->firstOrFail();
                $this->access->authorize($actor, self::MODULE, ModuleCapability::Edit, $vehicle);
                $this->access->authorize($actor, self::MODULE, ModuleCapability::Edit, $cost);
                if ($cost->category !== $attributes['category']) {
                    $this->assertCostPowertrain($vehicle, $attributes['category']);
                }
                if ($newInvoicePath !== null) {
                    $oldPath = $cost->invoice_path;
                    $cost->fill($this->invoiceAttributes($data['invoice'] ?? null, $newInvoicePath));
                } elseif (($data['remove_invoice'] ?? false) === true || ($data['remove_invoice'] ?? false) === '1') {
                    $oldPath = $cost->invoice_path;
                    $cost->fill(['invoice_path' => null, 'invoice_name' => null, 'invoice_mime' => null]);
                } else {
                    $oldPath = null;
                }
                $cost->fill($attributes);
                $cost->save();

                return [$cost, $vehicle, $oldPath];
            }, 3);
        } catch (Throwable $exception) {
            if ($newInvoicePath !== null) {
                Storage::disk('local')->delete($newInvoicePath);
            }
            if ($exception instanceof UniqueConstraintViolationException) {
                throw ValidationException::withMessages(['external_session_id' => 'A charging session with this ID already exists for this vehicle.']);
            }

            throw $exception;
        }

        if ($oldInvoicePath !== null && $oldInvoicePath !== $newInvoicePath) {
            Storage::disk('local')->delete($oldInvoicePath);
        }

        return $this->presentCost($actor, $cost, $vehicle);
    }

    /** @param array<string, mixed> $data
     * @return array<string, mixed>
     */
    private function costAttributes(array $data): array
    {
        $amount = VehicleDecimalValue::money($data['amount'] ?? null);
        $rawFuelLiters = $data['fuel_liters'] ?? null;
        $rawFuelUnitPrice = $data['fuel_unit_price'] ?? null;
        $rawFuelOdometerValue = $data['fuel_odometer_value'] ?? null;
        $fuelFullTank = filter_var($data['fuel_full_tank'] ?? false, FILTER_VALIDATE_BOOL);
        $hasFuelDetails = $rawFuelLiters !== null && $rawFuelLiters !== '' || $rawFuelUnitPrice !== null && $rawFuelUnitPrice !== '' || $rawFuelOdometerValue !== null && $rawFuelOdometerValue !== '' || $fuelFullTank;
        $rawChargingKwh = $data['charging_kwh'] ?? null;
        $rawChargingUnitPrice = $data['charging_unit_price'] ?? null;
        $rawChargingOdometer = $data['charging_odometer_value'] ?? null;
        $chargingFullCharge = filter_var($data['charging_full_charge'] ?? false, FILTER_VALIDATE_BOOL);
        $chargingKwh = $rawChargingKwh === null || $rawChargingKwh === '' ? null : VehicleDecimalValue::chargingEnergy($rawChargingKwh);
        $chargingUnitPrice = $rawChargingUnitPrice === null || $rawChargingUnitPrice === '' ? null : VehicleDecimalValue::chargingUnitPrice($rawChargingUnitPrice);
        $chargingOdometer = $rawChargingOdometer === null || $rawChargingOdometer === '' ? null : VehicleDecimalValue::distance($rawChargingOdometer);
        $fuelLiters = $rawFuelLiters === null || $rawFuelLiters === '' ? null : VehicleDecimalValue::fuelQuantity($rawFuelLiters);
        $fuelUnitPrice = $rawFuelUnitPrice === null || $rawFuelUnitPrice === '' ? null : VehicleDecimalValue::fuelUnitPrice($rawFuelUnitPrice);
        $fuelOdometerValue = $rawFuelOdometerValue === null || $rawFuelOdometerValue === '' ? null : VehicleDecimalValue::distance($rawFuelOdometerValue);

        if ($rawFuelLiters !== null && $rawFuelLiters !== '' && ($fuelLiters === null || preg_match('/\A0(?:\.0+)?\z/', $fuelLiters) === 1)) {
            throw ValidationException::withMessages(['fuel_liters' => 'Enter a positive fuel quantity with up to 11 whole and 3 fractional digits.']);
        }
        if ($rawFuelUnitPrice !== null && $rawFuelUnitPrice !== '' && ($fuelUnitPrice === null || preg_match('/\A0(?:\.0+)?\z/', $fuelUnitPrice) === 1)) {
            throw ValidationException::withMessages(['fuel_unit_price' => 'Enter a positive unit price with up to 10 whole and 4 fractional digits.']);
        }
        if ($rawFuelOdometerValue !== null && $rawFuelOdometerValue !== '' && $fuelOdometerValue === null) {
            throw ValidationException::withMessages(['fuel_odometer_value' => 'Enter a non-negative odometer value with up to 17 whole and 3 fractional digits.']);
        }
        if ($data['category'] !== 'fuel' && ($fuelLiters !== null || $fuelUnitPrice !== null || $fuelOdometerValue !== null || $fuelFullTank)) {
            throw ValidationException::withMessages(['category' => 'Fuel details are only available for fuel costs.']);
        }
        if ($data['category'] !== 'fuel' && $hasFuelDetails) {
            throw ValidationException::withMessages(['category' => 'Fuel details are only available for fuel costs.']);
        }
        if ($data['category'] === 'fuel') {
            $calculated = VehicleDecimalValue::calculateFuelValues($data['amount'] ?? null, $rawFuelLiters, $rawFuelUnitPrice);
            $amount = $calculated['amount'];
            $fuelLiters = $calculated['liters'];
            $fuelUnitPrice = $calculated['unit_price'];
            if ($fuelFullTank && ($fuelLiters === null || $fuelOdometerValue === null)) {
                throw ValidationException::withMessages(['fuel_full_tank' => 'A full-tank refueling record needs fuel quantity and an odometer reading.']);
            }
        } elseif ($data['category'] === 'charging') {
            $calculated = VehicleDecimalValue::calculateChargingValues($data['amount'] ?? null, $rawChargingKwh, $rawChargingUnitPrice);
            $amount = $calculated['amount'];
            $chargingKwh = $calculated['kwh'];
            $chargingUnitPrice = $calculated['unit_price'];
            if ($rawChargingOdometer !== null && $rawChargingOdometer !== '' && $chargingOdometer === null) {
                throw ValidationException::withMessages(['charging_odometer_value' => 'Enter a non-negative odometer value with up to 17 whole and 3 fractional digits.']);
            }
            if ($chargingFullCharge && ($chargingKwh === null || $chargingOdometer === null)) {
                throw ValidationException::withMessages(['charging_full_charge' => 'A full-charge record needs energy and an odometer reading.']);
            }
            if (($data['charging_start_soc'] ?? null) !== null && ($data['charging_end_soc'] ?? null) !== null && (int) $data['charging_end_soc'] < (int) $data['charging_start_soc']) {
                throw ValidationException::withMessages(['charging_end_soc' => 'The ending state of charge cannot be below the starting state of charge.']);
            }
        } elseif ($amount === null) {
            throw ValidationException::withMessages(['amount' => 'Enter a non-negative amount with up to 16 whole and 2 fractional digits.']);
        }

        $hasChargingDetails = $chargingKwh !== null || $chargingUnitPrice !== null || $chargingOdometer !== null
            || $this->hasOptionalValue($data['charging_charger_type'] ?? null)
            || $this->hasOptionalValue($data['charging_start_soc'] ?? null)
            || $this->hasOptionalValue($data['charging_end_soc'] ?? null)
            || $chargingFullCharge
            || $this->nullableTrim($data['charging_location'] ?? null) !== null
            || $this->nullableTrim($data['external_session_id'] ?? null) !== null;
        if ($data['category'] !== 'charging' && $hasChargingDetails) {
            throw ValidationException::withMessages(['category' => 'Charging details are only available for charging costs.']);
        }

        return [
            'category' => $data['category'],
            'amount' => $amount,
            'currency' => strtoupper($data['currency']),
            'period_start' => $data['period_start'],
            'period_end' => $data['period_end'] ?? null,
            'period' => $data['period'],
            'description' => $this->nullableTrim($data['description'] ?? null),
            'fuel_liters' => $fuelLiters,
            'fuel_unit_price' => $fuelUnitPrice,
            'fuel_odometer_value' => $fuelOdometerValue,
            'fuel_full_tank' => $fuelFullTank,
            'charging_kwh' => $chargingKwh,
            'charging_unit_price' => $chargingUnitPrice,
            'charging_odometer_value' => $chargingOdometer,
            'charging_charger_type' => $data['charging_charger_type'] ?? null,
            'charging_start_soc' => $data['charging_start_soc'] ?? null,
            'charging_end_soc' => $data['charging_end_soc'] ?? null,
            'charging_full_charge' => $chargingFullCharge,
            'charging_location' => $this->nullableTrim($data['charging_location'] ?? null),
            'external_session_id' => $this->nullableTrim($data['external_session_id'] ?? null),
        ];
    }

    /** @param list<array<string, mixed>> $sessions
     * @return array{vehicle_id: int, imported_count: int, duplicate_count: int, records: list<array<string, mixed>>}
     */
    public function importChargingSessions(User $actor, int $vehicleId, array $sessions, string $currency): array
    {
        $this->findVisibleVehicle($actor, $vehicleId, ModuleCapability::Create);
        $records = DB::transaction(function () use ($actor, $vehicleId, $sessions, $currency): array {
            $vehicle = Vehicle::query()->whereKey($vehicleId)->lockForUpdate()->firstOrFail();
            $this->access->authorize($actor, self::MODULE, ModuleCapability::Create, $vehicle);
            $this->assertCostPowertrain($vehicle, 'charging');
            $records = [];
            $duplicates = 0;

            foreach ($sessions as $session) {
                $externalId = $this->nullableTrim($session['external_session_id'] ?? null);
                if ($externalId !== null && $vehicle->costs()->where('external_session_id', $externalId)->exists()) {
                    $duplicates++;

                    continue;
                }

                $attributes = $this->costAttributes([
                    'category' => 'charging', 'amount' => $session['total_cost'], 'currency' => $currency,
                    'period_start' => $session['date'], 'period' => 'once',
                    'charging_kwh' => $session['kwh'], 'charging_odometer_value' => $session['odometer'] ?? null,
                    'charging_charger_type' => $session['charger_type'] ?? null,
                    'charging_start_soc' => $session['start_soc'] ?? null, 'charging_end_soc' => $session['end_soc'] ?? null,
                    'charging_location' => $session['location'] ?? null, 'external_session_id' => $externalId,
                    'charging_full_charge' => $session['full_charge'] ?? false,
                ]);
                $cost = $vehicle->costs()->create([
                    'owner_user_id' => $vehicle->owner_user_id, 'created_by_user_id' => $actor->id,
                    'is_private' => $vehicle->is_private, ...$attributes,
                ]);
                $this->access->authorize($actor, self::MODULE, ModuleCapability::Create, $cost);
                $records[] = $this->presentCost($actor, $cost, $vehicle);
            }

            return ['records' => $records, 'duplicates' => $duplicates];
        }, 3);

        return ['vehicle_id' => $vehicleId, 'imported_count' => count($records['records']), 'duplicate_count' => $records['duplicates'], 'records' => $records['records']];
    }

    private function assertCostPowertrain(Vehicle $vehicle, string $category): void
    {
        if ($category === 'charging' && ! in_array($vehicle->fuel_type, ['electric', 'hybrid'], true)) {
            throw ValidationException::withMessages(['category' => 'Charging costs require an electric or hybrid vehicle.']);
        }
        if ($category === 'fuel' && $vehicle->fuel_type === 'electric') {
            throw ValidationException::withMessages(['category' => 'Fuel costs are not available for electric vehicles.']);
        }
    }

    public function deleteRecord(User $actor, string $type, int $recordId): void
    {
        [$modelClass, $table] = match ($type) {
            'odometer' => [VehicleOdometerReading::class, 'vehicle_odometer_readings'],
            'maintenance' => [VehicleMaintenanceRecord::class, 'vehicle_maintenance_records'],
            'insurance' => [VehicleInsurancePolicy::class, 'vehicle_insurance_policies'],
            'costs' => [VehicleCost::class, 'vehicle_costs'],
            default => throw new \InvalidArgumentException('Unsupported vehicle history type.'),
        };
        /** @var VehicleOdometerReading|VehicleMaintenanceRecord|VehicleInsurancePolicy|VehicleCost $candidate */
        $candidate = $this->visibleResources($actor, $modelClass, $table, ModuleCapability::Edit, $modelClass::query())
            ->whereKey($recordId)
            ->firstOrFail();

        $invoicePath = DB::transaction(function () use ($actor, $candidate, $modelClass, $recordId, $type): ?string {
            $vehicle = Vehicle::query()->whereKey($candidate->vehicle_id)->lockForUpdate()->firstOrFail();
            $record = $modelClass::query()->whereKey($recordId)->lockForUpdate()->firstOrFail();
            $this->access->authorize($actor, self::MODULE, ModuleCapability::Edit, $vehicle);
            $this->access->authorize($actor, self::MODULE, ModuleCapability::Edit, $record);
            $invoicePath = $type === 'costs' ? $record->invoice_path : null;
            $record->delete();

            return $invoicePath;
        }, 3);

        if ($invoicePath !== null) {
            Storage::disk('local')->delete($invoicePath);
        }
    }

    /** @return array{path: string, mime: string, name: string} */
    public function invoice(User $actor, int $costId): array
    {
        /** @var VehicleCost $cost */
        $cost = $this->visibleResources($actor, VehicleCost::class, 'vehicle_costs', ModuleCapability::View, VehicleCost::query())
            ->whereKey($costId)->firstOrFail();
        $this->access->authorize($actor, self::MODULE, ModuleCapability::View, $cost);
        $this->findVisibleVehicle($actor, (int) $cost->vehicle_id, ModuleCapability::View);
        abort_if($cost->invoice_path === null || ! Storage::disk('local')->exists($cost->invoice_path), 404);

        return ['path' => Storage::disk('local')->path($cost->invoice_path), 'mime' => $cost->invoice_mime ?? 'application/octet-stream', 'name' => $cost->invoice_name ?? 'invoice'];
    }

    private function storeInvoice(mixed $invoice, User $actor): ?string
    {
        if (! $invoice instanceof UploadedFile) {
            return null;
        }

        $path = $invoice->store('vehicles/invoices/'.$actor->id, 'local');
        if ($path === false) {
            throw new \RuntimeException('The private vehicle invoice could not be stored.');
        }

        return $path;
    }

    /** @return array{invoice_path: ?string, invoice_name: ?string, invoice_mime: ?string} */
    private function invoiceAttributes(mixed $invoice, ?string $path): array
    {
        if (! $invoice instanceof UploadedFile || $path === null) {
            return ['invoice_path' => null, 'invoice_name' => null, 'invoice_mime' => null];
        }

        return [
            'invoice_path' => $path,
            'invoice_name' => mb_substr(basename($invoice->getClientOriginalName()), 0, 255),
            'invoice_mime' => $invoice->getMimeType(),
        ];
    }

    private function visibleVehicles(User $actor, ModuleCapability $capability): Builder
    {
        return $this->visibleResources($actor, Vehicle::class, 'vehicles', $capability, Vehicle::query());
    }

    private function findVisibleVehicle(User $actor, int $vehicleId, ModuleCapability $capability): Vehicle
    {
        $vehicle = $this->visibleVehicles($actor, $capability)->whereKey($vehicleId)->firstOrFail();
        $this->access->authorize($actor, self::MODULE, $capability, $vehicle);

        return $vehicle;
    }

    private function findVisibleOdometer(User $actor, int $readingId, ModuleCapability $capability): VehicleOdometerReading
    {
        $query = $this->visibleResources($actor, VehicleOdometerReading::class, 'vehicle_odometer_readings', $capability, VehicleOdometerReading::query());
        $reading = $query->whereKey($readingId)->firstOrFail();
        $this->access->authorize($actor, self::MODULE, $capability, $reading);

        return $reading;
    }

    /** @param class-string<Model> $modelClass */
    private function visibleResources(User $actor, string $modelClass, string $table, ModuleCapability $capability, Builder $query): Builder
    {
        $morphType = (new $modelClass)->getMorphClass();

        return $query->where(function (Builder $visible) use ($actor, $capability, $morphType, $table): void {
            $visible->where('is_private', false)
                ->orWhere('owner_user_id', $actor->id)
                ->orWhereExists(function (QueryBuilder $permissions) use ($actor, $capability, $morphType, $table): void {
                    $permissions->selectRaw('1')
                        ->from('resource_user_permissions')
                        ->whereColumn('resource_user_permissions.resource_id', $table.'.id')
                        ->where('resource_user_permissions.resource_type', $morphType)
                        ->where('resource_user_permissions.user_id', $actor->id)
                        ->where('resource_user_permissions.capability', $capability->value);
                });
        });
    }

    /** @return Collection<int, Model> */
    private function visibleTimelineRows(
        User $actor,
        string $table,
        string $dateColumn,
        string $valueColumn,
        string $start,
        string $end,
        Builder $query,
        string $morphType,
    ): Collection {
        return $query
            ->where(function (Builder $window) use ($table, $dateColumn, $start, $end): void {
                $window->whereBetween($dateColumn, [$start, $end])
                    ->orWhereRaw("{$table}.{$dateColumn} = (SELECT MAX(prior.{$dateColumn}) FROM {$table} AS prior WHERE prior.vehicle_id = {$table}.vehicle_id AND prior.{$dateColumn} < ?)", [$start]);
            })
            ->select(['id'])
            ->selectRaw("{$table}.{$dateColumn} AS reading_date")
            ->selectRaw("CASE WHEN {$table}.is_private = ? OR {$table}.owner_user_id = ? OR EXISTS (SELECT 1 FROM resource_user_permissions WHERE resource_user_permissions.resource_type = ? AND resource_user_permissions.resource_id = {$table}.id AND resource_user_permissions.user_id = ? AND resource_user_permissions.capability = ?) THEN {$table}.{$valueColumn} ELSE NULL END AS visible_value", [false, $actor->id, $morphType, $actor->id, ModuleCapability::View->value])
            ->orderBy($dateColumn)
            ->orderBy('id')
            ->get();
    }

    private function assertOdometerChronology(Vehicle $vehicle, string $date, string $value, ?int $exceptReadingId = null): void
    {
        $readings = $vehicle->odometerReadings()->when($exceptReadingId !== null, fn (Builder $query) => $query->whereKeyNot($exceptReadingId));

        if ($readings->where('reading_date', $date)->exists()) {
            throw ValidationException::withMessages(['reading_date' => 'This vehicle already has an odometer reading for that date.']);
        }

        $this->assertDistanceFitsTimeline($vehicle, $date, $value, $exceptReadingId);
    }

    private function assertDistanceFitsTimeline(Vehicle $vehicle, string $date, string $value, ?int $exceptReadingId = null): void
    {
        $previous = $this->mileageBoundary($vehicle, $date, true, $exceptReadingId);
        $next = $this->mileageBoundary($vehicle, $date, false, $exceptReadingId);

        if ($previous !== null && VehicleDecimalValue::compareDistance($previous, $value) > 0) {
            throw ValidationException::withMessages(['value' => 'An odometer reading cannot be lower than the previous chronological reading.']);
        }

        if ($next !== null && VehicleDecimalValue::compareDistance($value, $next) > 0) {
            throw ValidationException::withMessages(['value' => 'An odometer reading cannot be higher than the next chronological reading.']);
        }
    }

    private function mileageBoundary(Vehicle $vehicle, string $date, bool $before, ?int $exceptReadingId): ?string
    {
        $operator = $before ? '<' : '>';
        $readings = DB::table('vehicle_odometer_readings')
            ->where('vehicle_id', $vehicle->id)
            ->where('reading_date', $operator, $date)
            ->when($exceptReadingId !== null, fn (QueryBuilder $query) => $query->where('id', '<>', $exceptReadingId))
            ->select('value');
        $maintenance = DB::table('vehicle_maintenance_records')
            ->where('vehicle_id', $vehicle->id)
            ->whereNotNull('odometer_value')
            ->where('occurred_on', $operator, $date)
            ->selectRaw('odometer_value AS value');
        $events = $readings->unionAll($maintenance);
        $function = $before ? 'MAX' : 'MIN';
        $boundary = DB::query()->fromSub($events, 'vehicle_mileage_events')->selectRaw("{$function}(value) AS distance")->value('distance');

        return $boundary === null ? null : (string) $boundary;
    }

    private function canAccess(User $actor, ModuleCapability $capability, Model $resource): bool
    {
        try {
            $this->access->authorize($actor, self::MODULE, $capability, $resource);

            return true;
        } catch (AuthorizationException) {
            return false;
        }
    }

    /** @return array<string, mixed> */
    private function presentVehicle(Vehicle $vehicle): array
    {
        return [
            'id' => $vehicle->id,
            'name' => $vehicle->name,
            'make' => $vehicle->make,
            'model' => $vehicle->model,
            'model_year' => $vehicle->model_year,
            'fuel_type' => $vehicle->fuel_type,
            'odometer_unit' => $vehicle->odometer_unit,
            'description' => $vehicle->description,
            'visibility' => $vehicle->is_private ? 'private' : 'household',
            'created_at' => $vehicle->created_at?->toISOString(),
            'updated_at' => $vehicle->updated_at?->toISOString(),
        ];
    }

    /** @return array<string, mixed> */
    private function presentOdometer(User $actor, VehicleOdometerReading $reading, Vehicle $vehicle, ?VehicleOdometerReading $previous): array
    {
        $distance = $previous === null ? null : $this->subtractDistance((string) $reading->value, (string) $previous->value);
        $days = $previous === null ? null : CarbonImmutable::parse($previous->reading_date->format('Y-m-d'))->diffInDays(CarbonImmutable::parse($reading->reading_date->format('Y-m-d')));

        return [
            'id' => $reading->id,
            'reading_date' => $reading->reading_date->format('Y-m-d'),
            'value' => $reading->value,
            'unit' => $vehicle->odometer_unit,
            'distance_since_previous' => $distance,
            'days_since_previous' => $days,
            'note' => $reading->note,
            'revision_count' => (int) ($reading->revisions_count ?? 0),
            'can_edit' => $this->canEditRecord($actor, $reading, $vehicle),
            'created_at' => $reading->created_at?->toISOString(),
            'updated_at' => $reading->updated_at?->toISOString(),
        ];
    }

    /** @return array<string, mixed> */
    private function presentMaintenance(User $actor, VehicleMaintenanceRecord $record, ?Vehicle $vehicle): array
    {
        return [
            'id' => $record->id,
            'title' => $record->title,
            'service_type' => $record->service_type,
            'occurred_on' => $record->occurred_on->format('Y-m-d'),
            'next_due_on' => $record->next_due_on === null
                ? null
                : CarbonImmutable::parse($record->next_due_on)->format('Y-m-d'),
            'odometer_value' => $record->odometer_value,
            'odometer_unit' => $vehicle?->odometer_unit,
            'note' => $record->note,
            'can_edit' => $vehicle instanceof Vehicle && $this->canEditRecord($actor, $record, $vehicle),
        ];
    }

    /** @return array<string, mixed> */
    private function presentInsurance(User $actor, VehicleInsurancePolicy $policy, Vehicle $vehicle): array
    {
        return [
            'id' => $policy->id,
            'provider' => $policy->provider,
            'coverage_type' => $policy->coverage_type,
            'valid_from' => $policy->valid_from->format('Y-m-d'),
            'valid_until' => $policy->valid_until->format('Y-m-d'),
            'note' => $policy->note,
            'status' => CarbonImmutable::today()->gte($policy->valid_from) && CarbonImmutable::today()->lte($policy->valid_until)
                ? 'active'
                : ($policy->valid_until->lt(CarbonImmutable::today()) ? 'expired' : 'upcoming'),
            'can_edit' => $this->canEditRecord($actor, $policy, $vehicle),
        ];
    }

    /** @return array<string, mixed> */
    private function presentCost(User $actor, VehicleCost $cost, Vehicle $vehicle): array
    {
        return [
            'id' => $cost->id,
            'category' => $cost->category,
            'amount' => $cost->amount,
            'currency' => $cost->currency,
            'period_start' => $cost->period_start->format('Y-m-d'),
            'period_end' => $cost->period_end?->format('Y-m-d'),
            'period' => $cost->period,
            'description' => $cost->description,
            'fuel_liters' => $cost->fuel_liters === null ? null : (string) $cost->fuel_liters,
            'fuel_unit_price' => $cost->fuel_unit_price === null ? null : (string) $cost->fuel_unit_price,
            'fuel_odometer_value' => $cost->fuel_odometer_value === null ? null : (string) $cost->fuel_odometer_value,
            'fuel_full_tank' => (bool) $cost->fuel_full_tank,
            ...$this->fuelConsumptionForCost($actor, $cost, $vehicle),
            ...$this->chargingConsumptionForCost($actor, $cost, $vehicle),
            'fuel_cost_per_km' => $this->costPerKilometer($actor, $cost, $vehicle, 'fuel'),
            'charging_cost_per_km' => $this->costPerKilometer($actor, $cost, $vehicle, 'charging'),
            'charging_kwh' => $cost->charging_kwh === null ? null : (string) $cost->charging_kwh,
            'charging_unit_price' => $cost->charging_unit_price === null ? null : (string) $cost->charging_unit_price,
            'charging_odometer_value' => $cost->charging_odometer_value === null ? null : (string) $cost->charging_odometer_value,
            'charging_charger_type' => $cost->charging_charger_type,
            'charging_start_soc' => $cost->charging_start_soc,
            'charging_end_soc' => $cost->charging_end_soc,
            'charging_full_charge' => (bool) $cost->charging_full_charge,
            'charging_location' => $cost->charging_location,
            'external_session_id' => $cost->external_session_id,
            'can_edit' => $this->canEditRecord($actor, $cost, $vehicle),
            'invoice_url' => $cost->invoice_path === null ? null : '/api/vehicles/costs/'.$cost->id.'/invoice',
            'invoice_name' => $cost->invoice_name,
            'invoice_mime' => $cost->invoice_mime,
        ];
    }

    /** @return array{fuel_consumption_l_per_100km: ?string, fuel_consumption_unavailable_reason: ?string} */
    private function fuelConsumptionForCost(User $actor, VehicleCost $cost, Vehicle $vehicle): array
    {
        if ($cost->category !== 'fuel' || ! $cost->fuel_full_tank) {
            return ['fuel_consumption_l_per_100km' => null, 'fuel_consumption_unavailable_reason' => 'not_full_to_full'];
        }

        /** @var Collection<int, VehicleCost> $records */
        $records = $this->visibleResources($actor, VehicleCost::class, 'vehicle_costs', ModuleCapability::View, VehicleCost::query()->where('vehicle_id', $vehicle->id))
            ->where('category', 'fuel')
            ->reorder('period_start')
            ->orderBy('id')
            ->get();
        $previousFull = null;
        $seenCurrent = false;
        foreach ($records as $record) {
            if ((int) $record->getKey() === (int) $cost->getKey()) {
                $seenCurrent = true;
                break;
            }
            if (! $record->fuel_full_tank) {
                $previousFull = null;
            } else {
                $previousFull = $record;
            }
        }

        if (! $seenCurrent || $previousFull === null) {
            return ['fuel_consumption_l_per_100km' => null, 'fuel_consumption_unavailable_reason' => 'missing_previous_full_tank'];
        }
        if ($previousFull->fuel_odometer_value === null || $cost->fuel_odometer_value === null
            || $previousFull->fuel_liters === null || $cost->fuel_liters === null) {
            return ['fuel_consumption_l_per_100km' => null, 'fuel_consumption_unavailable_reason' => 'missing_odometer'];
        }

        $distance = BigDecimal::of((string) $cost->fuel_odometer_value)->minus((string) $previousFull->fuel_odometer_value);
        if ($distance->isLessThanOrEqualTo(BigDecimal::zero())) {
            return ['fuel_consumption_l_per_100km' => null, 'fuel_consumption_unavailable_reason' => 'non_comparable'];
        }

        $distanceInKilometers = $vehicle->odometer_unit === 'mi'
            ? $distance->multipliedBy('1.609344')
            : $distance;
        $consumption = BigDecimal::of((string) $cost->fuel_liters)
            ->dividedBy($distanceInKilometers, 3, RoundingMode::HalfUp)
            ->multipliedBy('100')
            ->toScale(3, RoundingMode::HalfUp)
            ->__toString();

        return ['fuel_consumption_l_per_100km' => $consumption, 'fuel_consumption_unavailable_reason' => null];
    }

    /** @return array{charging_consumption_kwh_per_100km: ?string, charging_consumption_unavailable_reason: ?string} */
    private function chargingConsumptionForCost(User $actor, VehicleCost $cost, Vehicle $vehicle): array
    {
        if ($cost->category !== 'charging' || ! $cost->charging_full_charge) {
            return ['charging_consumption_kwh_per_100km' => null, 'charging_consumption_unavailable_reason' => 'not_full_to_full'];
        }

        $records = $this->visibleResources($actor, VehicleCost::class, 'vehicle_costs', ModuleCapability::View, VehicleCost::query()->where('vehicle_id', $vehicle->id))
            ->where('category', 'charging')->reorder('period_start')->orderBy('id')->get();
        $previousFull = null;
        foreach ($records as $record) {
            if ((int) $record->getKey() === (int) $cost->getKey()) {
                break;
            }
            $previousFull = $record->charging_full_charge ? $record : null;
        }

        if ($previousFull === null || $previousFull->charging_odometer_value === null || $cost->charging_odometer_value === null || $cost->charging_kwh === null) {
            return ['charging_consumption_kwh_per_100km' => null, 'charging_consumption_unavailable_reason' => 'missing_previous_full_charge'];
        }
        $distance = BigDecimal::of((string) $cost->charging_odometer_value)->minus((string) $previousFull->charging_odometer_value);
        if ($distance->isLessThanOrEqualTo(BigDecimal::zero())) {
            return ['charging_consumption_kwh_per_100km' => null, 'charging_consumption_unavailable_reason' => 'non_comparable'];
        }
        $distanceInKilometers = $vehicle->odometer_unit === 'mi' ? $distance->multipliedBy('1.609344') : $distance;
        $consumption = BigDecimal::of((string) $cost->charging_kwh)->dividedBy($distanceInKilometers, 3, RoundingMode::HalfUp)->multipliedBy('100')->toScale(3, RoundingMode::HalfUp)->__toString();

        return ['charging_consumption_kwh_per_100km' => $consumption, 'charging_consumption_unavailable_reason' => null];
    }

    private function costPerKilometer(User $actor, VehicleCost $cost, Vehicle $vehicle, string $category): ?string
    {
        $isFuel = $category === 'fuel';
        $isFull = $isFuel ? $cost->fuel_full_tank : $cost->charging_full_charge;
        $odometer = $isFuel ? $cost->fuel_odometer_value : $cost->charging_odometer_value;
        if ($cost->category !== $category || ! $isFull || $odometer === null) {
            return null;
        }
        $records = $this->visibleResources($actor, VehicleCost::class, 'vehicle_costs', ModuleCapability::View, VehicleCost::query()->where('vehicle_id', $vehicle->id))
            ->where('category', $category)->reorder('period_start')->orderBy('id')->get();
        $previous = null;
        foreach ($records as $record) {
            if ((int) $record->getKey() === (int) $cost->getKey()) {
                break;
            }
            $previous = ($isFuel ? $record->fuel_full_tank : $record->charging_full_charge) ? $record : null;
        }
        if ($previous === null) {
            return null;
        }
        $previousOdometer = $isFuel ? $previous->fuel_odometer_value : $previous->charging_odometer_value;
        if ($previousOdometer === null) {
            return null;
        }
        $distance = BigDecimal::of((string) $odometer)->minus((string) $previousOdometer);
        if ($distance->isLessThanOrEqualTo(BigDecimal::zero())) {
            return null;
        }
        $kilometers = $vehicle->odometer_unit === 'mi' ? $distance->multipliedBy('1.609344') : $distance;

        return BigDecimal::of((string) $cost->amount)->dividedBy($kilometers, 4, RoundingMode::HalfUp)->toScale(4, RoundingMode::HalfUp)->__toString();
    }

    private function canEditRecord(User $actor, Model $record, Vehicle $vehicle): bool
    {
        try {
            $this->access->authorize($actor, self::MODULE, ModuleCapability::Edit, $vehicle);
            $this->access->authorize($actor, self::MODULE, ModuleCapability::Edit, $record);

            return true;
        } catch (AuthorizationException) {
            return false;
        }
    }

    private function subtractDistance(string $larger, string $smaller): string
    {
        $left = $this->scaledDistance($larger);
        $right = $this->scaledDistance($smaller);
        $result = '';
        $borrow = 0;

        for ($index = strlen($left) - 1; $index >= 0; $index--) {
            $digit = (int) $left[$index] - (int) $right[$index] - $borrow;
            $borrow = $digit < 0 ? 1 : 0;
            $result = (string) ($digit < 0 ? $digit + 10 : $digit).$result;
        }

        $whole = ltrim(substr($result, 0, -3), '0');

        return ($whole === '' ? '0' : $whole).'.'.substr($result, -3);
    }

    private function scaledDistance(string $value): string
    {
        [$whole, $fraction] = array_pad(explode('.', $value, 2), 2, '');

        return str_pad($whole, 17, '0', STR_PAD_LEFT).str_pad($fraction, 3, '0');
    }

    private function nullableDistance(mixed $value): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }

        return VehicleDecimalValue::distance($value)
            ?? throw ValidationException::withMessages(['odometer_value' => 'Enter a non-negative distance with up to 17 whole and 3 fractional digits.']);
    }

    private function nullableTrim(?string $value): ?string
    {
        $trimmed = trim($value ?? '');

        return $trimmed === '' ? null : $trimmed;
    }

    private function hasOptionalValue(mixed $value): bool
    {
        return $value !== null && (! is_string($value) || trim($value) !== '');
    }
}
