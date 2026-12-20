<?php

use App\Models\AiContextEntry;
use App\Models\HouseholdSettings;
use App\Models\McpActivityLog;
use App\Models\HouseholdTask;
use App\Models\User;
use App\Services\Notifications\NotificationService;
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

Artisan::command('mcp:prune-activity', function (): void {
    $days = max(7, min(365, (int) HouseholdSettings::query()->value('mcp_activity_retention_days')));
    $deleted = McpActivityLog::query()->where('created_at', '<', now()->subDays($days))->delete();
    $this->info("Removed {$deleted} expired MCP activity entries.");
})->purpose('Delete expired MCP activity metadata');

Schedule::command('mcp:prune-activity')->daily()->withoutOverlapping();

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

Artisan::command('metricove:prune-reminders', function (ReminderService $reminders): void {
    $this->info('Pruned '.$reminders->prune().' expired reminders.');
})->purpose('Prune expired household reminder inbox entries');
Schedule::command('metricove:prune-reminders')->daily()->withoutOverlapping();

Artisan::command('notifications:scan-tasks', function (NotificationService $notifications): void {
    HouseholdTask::query()->where('is_completed', false)->whereNotNull('due_at')->where('due_at', '<=', now()->addDay())
        ->with(['assignee', 'createdBy'])->chunkById(100, function ($tasks) use ($notifications): void {
            foreach ($tasks as $task) {
                $recipients = collect([$task->assignee, $task->createdBy])->filter(fn ($user): bool => $user instanceof User)->unique('id');
                foreach ($recipients as $recipient) {
                    $source = (int) $recipient->id === (int) $task->assignee_user_id ? 'task_due' : 'task_assigned';
                    $notifications->notify($recipient, $source, 'tasks', $task, $source === 'task_due' ? 'Task due' : 'Task assigned', [], $source.':'.$task->id.':'.$task->due_at?->format('Y-m-d'));
                }
            }
        });
})->purpose('Create permission-aware task due and assignment notifications');
Schedule::command('notifications:scan-tasks')->everyFifteenMinutes()->withoutOverlapping();
