<?php

namespace App\Services\Dashboard;

use App\Models\User;

/** @phpstan-type LayoutEntry array{key: string, hidden: bool, size: "small"|"large"} */
class TodayLayoutService
{
    public const KEYS = ['due', 'meals', 'shopping', 'pantry', 'readings', 'analytics'];

    public const SIZES = ['small', 'large'];

    public function __construct(private readonly TodayDashboardService $dashboard) {}

    /** @return list<LayoutEntry> */
    public function show(User $member): array
    {
        return $this->filter($member, $member->today_layout ?? []);
    }

    /**
     * @param  list<LayoutEntry>  $layout
     * @return list<LayoutEntry>
     */
    public function update(User $member, array $layout): array
    {
        $layout = $this->filter($member, $layout);
        $member->today_layout = $layout;
        $member->saveOrFail();

        return $layout;
    }

    public function reset(User $member): void
    {
        $member->today_layout = null;
        $member->saveOrFail();
    }

    /**
     * @param  list<LayoutEntry>  $layout
     * @return list<LayoutEntry>
     */
    private function filter(User $member, array $layout): array
    {
        if ($layout === []) {
            return [];
        }

        $available = $this->dashboard->availableWidgets($member);

        return array_values(array_filter($layout, static fn (array $entry): bool => in_array($entry['key'], $available, true)));
    }
}
