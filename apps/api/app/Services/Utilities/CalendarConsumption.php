<?php

namespace App\Services\Utilities;

use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Carbon\CarbonImmutable;

/** Allocates visible reading intervals across the calendar days they cover. */
final class CalendarConsumption
{
    /**
     * @param  list<array{start_date: string, end_date: string, consumption: string}>  $intervals
     * @return array<string, string>
     */
    public function spreadByDay(array $intervals, string $from, string $through): array
    {
        $start = CarbonImmutable::parse($from);
        $endExclusive = CarbonImmutable::parse($through);
        $daily = [];

        foreach ($intervals as $interval) {
            $intervalStart = CarbonImmutable::parse($interval['start_date']);
            $intervalEnd = CarbonImmutable::parse($interval['end_date']);
            $days = (int) $intervalStart->diffInDays($intervalEnd);
            if ($days <= 0) {
                continue;
            }

            $clippedStart = $intervalStart->greaterThan($start) ? $intervalStart : $start;
            $clippedEnd = $intervalEnd->lessThan($endExclusive) ? $intervalEnd : $endExclusive;
            if (! $clippedStart->lessThan($clippedEnd)) {
                continue;
            }

            $consumption = BigDecimal::of($interval['consumption']);
            $previous = $this->cumulative($consumption, (int) $intervalStart->diffInDays($clippedStart), $days);
            for ($date = $clippedStart; $date->lessThan($clippedEnd); $date = $date->addDay()) {
                $offset = (int) $intervalStart->diffInDays($date) + 1;
                $cumulative = $this->cumulative($consumption, $offset, $days);
                $amount = $cumulative->minus($previous)->toScale(6, RoundingMode::HalfUp)->__toString();
                $key = $date->format('Y-m-d');
                $daily[$key] = isset($daily[$key])
                    ? BigDecimal::of($daily[$key])->plus($amount)->toScale(6)->__toString()
                    : $amount;
                $previous = $cumulative;
            }
        }

        ksort($daily);

        return $daily;
    }

    /**
     * @param  list<array{start_date: string, end_date: string, consumption: string}>  $intervals
     * @return array{months: list<array{month: string, consumption: ?string, projected: ?string, measured_days: int, days_in_month: int}>, average_daily: ?string, average_monthly: ?string}
     */
    public function monthly(array $intervals, CarbonImmutable $today, ?string $latestVisibleReadingDate = null): array
    {
        if ($intervals === []) {
            return ['months' => [], 'average_daily' => null, 'average_monthly' => null];
        }

        $latest = null;
        $firstMeasured = null;
        foreach ($intervals as $interval) {
            $end = CarbonImmutable::parse($interval['end_date']);
            $start = CarbonImmutable::parse($interval['start_date']);
            $latest = $latest === null || $end->greaterThan($latest) ? $end : $latest;
            $firstMeasured = $firstMeasured === null || $start->lessThan($firstMeasured) ? $start : $firstMeasured;
        }
        if ($latestVisibleReadingDate !== null) {
            $visibleLatest = CarbonImmutable::parse($latestVisibleReadingDate);
            if ($visibleLatest->greaterThan($latest)) {
                $latest = $visibleLatest;
            }
        }

        $monthFloor = $today->startOfMonth()->subMonths(11);
        $firstMonth = $firstMeasured->startOfMonth()->greaterThan($monthFloor) ? $firstMeasured->startOfMonth() : $monthFloor;
        $measurementFrom = $latest->subDays(365);
        $daily = $this->spreadByDay($intervals, $firstMonth->format('Y-m-d'), $latest->format('Y-m-d'));
        $windowDaily = $this->spreadByDay($intervals, $measurementFrom->format('Y-m-d'), $latest->format('Y-m-d'));
        $measuredDays = count($windowDaily);
        $measuredConsumption = '0.000000';
        foreach ($windowDaily as $amount) {
            $measuredConsumption = BigDecimal::of($measuredConsumption)->plus($amount)->toScale(6)->__toString();
        }

        $fresh = ! $latest->lessThan($today->subDays(365));
        $averageDaily = ! $fresh || $measuredDays === 0
            ? null
            : BigDecimal::of($measuredConsumption)->dividedBy((string) $measuredDays, 6, RoundingMode::HalfUp)->__toString();
        $averageMonthly = $averageDaily === null
            ? null
            : BigDecimal::of($averageDaily)->multipliedBy('365')->dividedBy('12', 6, RoundingMode::HalfUp)->__toString();
        $months = [];
        $lastMonth = $averageDaily === null ? $latest->startOfMonth() : $today->startOfMonth()->addMonths(3);

        for ($month = $firstMonth; $month->lessThanOrEqualTo($lastMonth); $month = $month->addMonth()) {
            $daysInMonth = (int) $month->daysInMonth;
            $measured = '0.000000';
            $count = 0;
            for ($day = 1; $day <= $daysInMonth; $day++) {
                $date = $month->day($day)->format('Y-m-d');
                if (isset($daily[$date])) {
                    $measured = BigDecimal::of($measured)->plus($daily[$date])->toScale(6)->__toString();
                    $count++;
                }
            }

            $projected = null;
            if ($averageDaily !== null && $month->endOfMonth()->greaterThanOrEqualTo($latest)) {
                $futureStart = $month->greaterThan($latest->startOfMonth()) ? $month : $latest;
                $futureDays = max(0, $daysInMonth - (int) $futureStart->day + 1);
                if ($futureDays > 0) {
                    $projected = BigDecimal::of($measured)
                        ->plus(BigDecimal::of($averageDaily)->multipliedBy((string) $futureDays))
                        ->toScale(6, RoundingMode::HalfUp)->__toString();
                }
            }

            $months[] = [
                'month' => $month->format('Y-m'),
                'consumption' => $count === 0 ? null : $measured,
                'projected' => $projected,
                'measured_days' => $count,
                'days_in_month' => $daysInMonth,
            ];
        }

        return ['months' => $months, 'average_daily' => $averageDaily, 'average_monthly' => $averageMonthly];
    }

    private function cumulative(BigDecimal $consumption, int $days, int $totalDays): BigDecimal
    {
        return $consumption->multipliedBy((string) $days)
            ->dividedBy((string) $totalDays, 6, RoundingMode::HalfUp);
    }
}
