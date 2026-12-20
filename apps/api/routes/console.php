<?php

use App\Models\AiContextEntry;
use App\Models\HouseholdSettings;
use App\Models\McpActivityLog;
use App\Services\Reminders\ReminderService;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Artisan::command('metricove:purge-ai-context', function (): void {
    $deleted = AiContextEntry::query()->whereNotNull('expires_at')->where('expires_at', '<=', now())->delete();
    $this->info("Removed {$deleted} expired AI context entries.");
})->purpose('Delete expired personal AI context entries');

Schedule::command('metricove:purge-ai-context')->hourly();

Artisan::command('metricove:purge-mcp-activity', function (): void {
    $days = max(7, min(365, (int) HouseholdSettings::query()->value('mcp_activity_retention_days')));
    $deleted = McpActivityLog::query()->where('created_at', '<', now()->subDays($days))->delete();
    $this->info("Removed {$deleted} expired MCP activity entries.");
})->purpose('Delete expired MCP activity metadata');

Schedule::command('metricove:purge-mcp-activity')->daily()->withoutOverlapping();

Artisan::command('metricove:generate-reminders', function (ReminderService $reminders): void {
    $result = $reminders->generate();
    $this->info("Created {$result['created']} reminders and sent {$result['sent']} opted-in reminder emails.");
})->purpose('Generate permission-aware household reminders');

Schedule::command('metricove:generate-reminders')->dailyAt('08:00')->withoutOverlapping();

Artisan::command('metricove:generate-task-reminders', function (ReminderService $reminders): void {
    $result = $reminders->generateTaskReminders();
    $this->info("Created {$result['created']} task reminders and sent {$result['sent']} opted-in reminder emails.");
})->purpose('Generate permission-aware task checklist reminders');

Schedule::command('metricove:generate-task-reminders')->everyMinute()->withoutOverlapping();
