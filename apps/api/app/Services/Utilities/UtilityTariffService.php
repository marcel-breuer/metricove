<?php

namespace App\Services\Utilities;

use App\Enums\ModuleCapability;
use App\Models\HouseholdAuditEvent;
use App\Models\User;
use App\Models\UtilityMeter;
use App\Models\UtilityReading;
use App\Models\UtilityTariff;
use App\Services\Modules\ModuleAccessService;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class UtilityTariffService
{
    public function __construct(private readonly ModuleAccessService $access) {}

    /** @return array{tariffs: list<array<string, mixed>>, can_create: bool, can_edit: bool} */
    public function index(User $actor, int $meterId): array
    {
        $meter = $this->meter($actor, $meterId, ModuleCapability::View);
        $canCreate = $this->can($actor, $meter, ModuleCapability::Create);
        $canEdit = $this->can($actor, $meter, ModuleCapability::Edit);

        return ['tariffs' => $meter->tariffs()->orderBy('valid_from')->orderBy('id')->get()->map($this->present(...))->all(), 'can_create' => $canCreate, 'can_edit' => $canEdit];
    }

    /** @param array<string, mixed> $data @return array<string, mixed> */
    public function create(User $actor, int $meterId, array $data): array
    {
        $meter = $this->meter($actor, $meterId, ModuleCapability::Create);
        $tariff = DB::transaction(function () use ($actor, $meter, $data): UtilityTariff {
            $locked = UtilityMeter::query()->whereKey($meter->id)->lockForUpdate()->firstOrFail();
            $this->access->authorize($actor, 'utilities', ModuleCapability::Create, $locked);
            if ($locked->tariffs()->whereDate('valid_from', $data['valid_from'])->exists()) {
                throw ValidationException::withMessages(['valid_from' => 'A tariff already starts on this date.']);
            }
            $tariff = $locked->tariffs()->create($this->attributes($data));
            $this->audit($actor, 'utility_tariff.created', $locked, $tariff);

            return $tariff;
        }, 3);

        return $this->present($tariff);
    }

    /** @param array<string, mixed> $data @return array<string, mixed> */
    public function update(User $actor, int $meterId, int $tariffId, array $data): array
    {
        $meter = $this->meter($actor, $meterId, ModuleCapability::Edit);
        $tariff = DB::transaction(function () use ($actor, $meter, $tariffId, $data): UtilityTariff {
            $locked = UtilityMeter::query()->whereKey($meter->id)->lockForUpdate()->firstOrFail();
            $this->access->authorize($actor, 'utilities', ModuleCapability::Edit, $locked);
            $tariff = $locked->tariffs()->whereKey($tariffId)->lockForUpdate()->firstOrFail();
            if ($tariff->version !== (int) $data['version']) {
                throw ValidationException::withMessages(['version' => 'This tariff changed. Reload it before saving.']);
            }
            if ($locked->tariffs()->whereDate('valid_from', $data['valid_from'])->whereKeyNot($tariffId)->exists()) {
                throw ValidationException::withMessages(['valid_from' => 'A tariff already starts on this date.']);
            }
            $tariff->fill($this->attributes($data));
            $tariff->version++;
            $tariff->save();
            $this->audit($actor, 'utility_tariff.updated', $locked, $tariff);

            return $tariff->fresh();
        }, 3);

        return $this->present($tariff);
    }

    public function delete(User $actor, int $meterId, int $tariffId): void
    {
        $meter = $this->meter($actor, $meterId, ModuleCapability::Edit);
        DB::transaction(function () use ($actor, $meter, $tariffId): void {
            $locked = UtilityMeter::query()->whereKey($meter->id)->lockForUpdate()->firstOrFail();
            $this->access->authorize($actor, 'utilities', ModuleCapability::Edit, $locked);
            $tariff = $locked->tariffs()->whereKey($tariffId)->lockForUpdate()->firstOrFail();
            $this->audit($actor, 'utility_tariff.deleted', $locked, $tariff);
            $tariff->delete();
        }, 3);
    }

    /** @return array<string, mixed> */
    public function costSummary(User $actor, int $meterId, ?string $from = null, ?string $to = null): array
    {
        $meter = $this->meter($actor, $meterId, ModuleCapability::View);
        $start = CarbonImmutable::parse($from ?? now()->startOfYear()->toDateString());
        $end = CarbonImmutable::parse($to ?? CarbonImmutable::today()->toDateString());
        if ($end->lt($start)) {
            throw ValidationException::withMessages(['to' => 'The end date must not precede the start date.']);
        }
        $today = CarbonImmutable::today();
        $periodEndForElapsed = $end->lessThan($today) ? $end : $today;
        $elapsedDays = (int) max(1, $start->diffInDays($periodEndForElapsed) + 1);
        $allTariffs = $meter->tariffs()->orderBy('valid_from')->get();
        $readings = $meter->readings()->orderBy('reading_date')->orderBy('id')->get();
        $previous = null;
        $intervalCosts = [];
        $intervalConsumption = [];
        $unavailable = null;

        foreach ($readings as $reading) {
            try {
                $this->access->authorize($actor, 'utilities', ModuleCapability::View, $reading);
            } catch (AuthorizationException) {
                $previous = null;
                continue;
            }
            if ($previous instanceof UtilityReading) {
                $intervalStart = CarbonImmutable::parse($previous->reading_date->format('Y-m-d'));
                $intervalEnd = CarbonImmutable::parse($reading->reading_date->format('Y-m-d'));
                if ($intervalEnd->greaterThanOrEqualTo($start) && $intervalEnd->lessThanOrEqualTo($end)) {
                    $usage = DecimalValue::subtract((string) $reading->value, (string) $previous->value);
                    $intervalConsumption[] = $usage;
                    $tariffChangedMidInterval = DecimalValue::compare($usage, '0') > 0 && $allTariffs->contains(
                        fn (UtilityTariff $item): bool => $item->valid_from->greaterThan($intervalStart) && $item->valid_from->lessThanOrEqualTo($intervalEnd),
                    );
                    if ($tariffChangedMidInterval) {
                        $unavailable ??= 'tariff_change_inside_reading_interval';
                        $previous = $reading;
                        continue;
                    }
                    $tariff = $allTariffs->last(fn (UtilityTariff $item): bool => $item->valid_from->format('Y-m-d') <= $intervalEnd->toDateString());
                    if (! $tariff instanceof UtilityTariff) {
                        $unavailable ??= 'missing_tariff';
                    } else {
                        $intervalCosts[] = UtilityDecimalMath::moneyProduct($usage, (string) $tariff->unit_price);
                    }
                }
            }
            $previous = $reading;
        }

        $consumption = $intervalConsumption === [] ? null : $this->sumUsage($intervalConsumption);
        $fees = [];
        $advances = [];
        $advanceComplete = true;
        $feeUnavailable = null;
        $advanceUnavailable = null;
        $month = $start->startOfMonth();
        $lastMonth = $end->startOfMonth();
        while ($month->lte($lastMonth)) {
            if ($allTariffs->contains(fn (UtilityTariff $item): bool => $item->valid_from->greaterThan($month) && $item->valid_from->lessThanOrEqualTo($month->endOfMonth()))) {
                $feeUnavailable ??= 'tariff_change_inside_month';
                $advanceUnavailable ??= 'tariff_change_inside_month';
                $advanceComplete = false;
            }
            $tariff = $allTariffs->last(fn (UtilityTariff $item): bool => $item->valid_from->format('Y-m-d') <= $month->endOfMonth()->toDateString());
            if ($tariff instanceof UtilityTariff) {
                if ($tariff->base_fee_monthly !== null) { $fees[] = (string) $tariff->base_fee_monthly; }
                if ($tariff->advance_payment_monthly !== null) { $advances[] = (string) $tariff->advance_payment_monthly; }
                else { $advanceComplete = false; }
            } else {
                $advanceComplete = false;
                $feeUnavailable ??= 'missing_tariff';
                $advanceUnavailable ??= 'missing_tariff';
            }
            $month = $month->addMonth();
        }
        $baseFees = UtilityDecimalMath::sumMoney($fees);
        $total = $unavailable === null && $feeUnavailable === null && $consumption !== null
            ? UtilityDecimalMath::sumMoney([...$intervalCosts, $baseFees])
            : null;
        $advance = $advanceComplete ? UtilityDecimalMath::sumMoney($advances) : null;
        $difference = $total === null || $advance === null ? null : UtilityDecimalMath::differenceMoney($total, $advance);
        $isYearToDate = $start->equalTo($today->startOfYear()) && $end->equalTo($today);
        $forecast = $total !== null && $isYearToDate && $elapsedDays > 0
            ? UtilityDecimalMath::annualizedMoney($total, (int) $start->daysInYear, $elapsedDays)
            : null;
        $costReason = $unavailable ?? $feeUnavailable ?? ($consumption === null ? 'insufficient_readings' : null);
        $forecastReason = $forecast === null ? ($costReason ?? 'not_year_to_date') : null;
        $advanceReason = $advance === null ? ($advanceUnavailable ?? 'missing_advance_payment') : null;

        return [
            'period' => ['from' => $start->toDateString(), 'to' => $end->toDateString()],
            'currency' => (string) $actor->default_currency,
            'consumption' => $consumption,
            'cost' => $total,
            'base_fees' => $consumption === null || $feeUnavailable !== null ? null : $baseFees,
            'forecast_yearly' => $forecast,
            'advance_payment' => $advance,
            'advance_status' => $difference === null ? null : ($difference > 0 ? 'under' : ($difference < 0 ? 'over' : 'ok')),
            'advance_difference' => $difference,
            'cost_unavailable_reason' => $costReason,
            'forecast_unavailable_reason' => $forecastReason,
            'advance_unavailable_reason' => $advanceReason,
            'unavailable_reason' => $costReason ?? $forecastReason ?? $advanceReason,
        ];
    }

    private function meter(User $actor, int $id, ModuleCapability $capability): UtilityMeter
    {
        $type = (new UtilityMeter)->getMorphClass();
        $meter = UtilityMeter::query()->whereKey($id)->where(function (Builder $query) use ($actor, $type, $capability): void {
            $query->where('is_private', false)->orWhere('owner_user_id', $actor->id)->orWhereExists(function (QueryBuilder $permissions) use ($actor, $type, $capability): void {
                $permissions->selectRaw('1')->from('resource_user_permissions')->whereColumn('resource_user_permissions.resource_id', 'utility_meters.id')->where('resource_user_permissions.resource_type', $type)->where('resource_user_permissions.user_id', $actor->id)->where('resource_user_permissions.capability', $capability->value);
            });
        })->firstOrFail();
        $this->access->authorize($actor, 'utilities', $capability, $meter);

        return $meter;
    }

    /** @param array<string, mixed> $data @return array<string, mixed> */
    private function attributes(array $data): array
    {
        foreach (['unit_price', 'base_fee_monthly', 'advance_payment_monthly'] as $field) {
            $data[$field] = isset($data[$field]) && $data[$field] !== '' ? DecimalValue::normalize($data[$field]) : null;
        }

        return [
            'valid_from' => $data['valid_from'], 'unit_price' => $data['unit_price'],
            'base_fee_monthly' => $data['base_fee_monthly'], 'advance_payment_monthly' => $data['advance_payment_monthly'],
            'note' => isset($data['note']) ? trim((string) $data['note']) ?: null : null,
        ];
    }

    /** @return array<string, mixed> */
    private function present(UtilityTariff $tariff): array
    {
        return ['id' => $tariff->id, 'valid_from' => $tariff->valid_from->format('Y-m-d'), 'unit_price' => (string) $tariff->unit_price,
            'base_fee_monthly' => $tariff->base_fee_monthly, 'advance_payment_monthly' => $tariff->advance_payment_monthly,
            'note' => $tariff->note, 'version' => $tariff->version];
    }

    private function audit(User $actor, string $action, UtilityMeter $meter, UtilityTariff $tariff): void
    {
        HouseholdAuditEvent::query()->create(['actor_user_id' => $actor->id, 'action' => $action,
            'details' => ['meter_id' => $meter->id, 'tariff_id' => $tariff->id], 'created_at' => now()]);
    }

    private function can(User $actor, UtilityMeter $meter, ModuleCapability $capability): bool
    {
        try {
            $this->access->authorize($actor, 'utilities', $capability, $meter);

            return true;
        } catch (AuthorizationException) {
            return false;
        }
    }

    /** @param list<string> $values */
    private function sumUsage(array $values): string { return UtilityDecimalMath::sumQuantity($values); }
}
