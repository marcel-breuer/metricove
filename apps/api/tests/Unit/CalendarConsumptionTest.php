<?php

namespace Tests\Unit;

use App\Services\Utilities\CalendarConsumption;
use Carbon\CarbonImmutable;
use PHPUnit\Framework\TestCase;

class CalendarConsumptionTest extends TestCase
{
    public function test_interval_splits_over_calendar_months_and_preserves_every_decimal(): void
    {
        $daily = (new CalendarConsumption)->spreadByDay([
            ['start_date' => '2026-08-01', 'end_date' => '2026-12-31', 'consumption' => '152.000000'],
        ], '2026-08-01', '2027-01-01');

        $monthly = [];
        foreach ($daily as $date => $amount) {
            $month = substr($date, 0, 7);
            $monthly[$month] = ($monthly[$month] ?? 0) + (float) $amount;
        }

        $this->assertSame([
            '2026-08' => 31.0,
            '2026-09' => 30.0,
            '2026-10' => 31.0,
            '2026-11' => 30.0,
            '2026-12' => 30.0,
        ], $monthly);
        $this->assertCount(152, $daily);
    }

    public function test_first_of_month_readings_cover_the_previous_month_and_leap_february(): void
    {
        $daily = (new CalendarConsumption)->spreadByDay([
            ['start_date' => '2024-02-01', 'end_date' => '2024-03-01', 'consumption' => '29.000000'],
        ], '2024-02-01', '2024-03-02');

        $this->assertCount(29, $daily);
        $this->assertSame('1.000000', $daily['2024-02-29']);
        $this->assertSame('29.000000', number_format(array_sum(array_map('floatval', $daily)), 6, '.', ''));
    }

    public function test_rounding_parts_still_sum_to_the_interval_total(): void
    {
        $daily = (new CalendarConsumption)->spreadByDay([
            ['start_date' => '2026-01-01', 'end_date' => '2026-01-04', 'consumption' => '100.000000'],
        ], '2026-01-01', '2026-01-04');

        $this->assertSame(['33.333333', '33.333334', '33.333333'], array_values($daily));
    }

    public function test_monthly_projection_uses_measured_days_and_starts_future_use_at_latest_reading(): void
    {
        CarbonImmutable::setTestNow('2027-01-15 12:00:00');
        $monthly = (new CalendarConsumption)->monthly([
            ['start_date' => '2026-12-01', 'end_date' => '2026-12-11', 'consumption' => '20.000000'],
        ], CarbonImmutable::today());

        $this->assertSame('2.000000', $monthly['average_daily']);
        $this->assertSame('60.833333', $monthly['average_monthly']);
        $this->assertSame('20.000000', $monthly['months'][0]['consumption']);
        $this->assertSame(10, $monthly['months'][0]['measured_days']);
        $this->assertSame('62.000000', $monthly['months'][0]['projected']);
        CarbonImmutable::setTestNow();
    }
}
