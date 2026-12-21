<?php

use App\Exceptions\ModuleDisabled;
use App\Exceptions\ModuleNotFound;
use App\Mail\AnalyticsMonthlyDigest;
use App\Models\AiContextEntry;
use App\Models\HouseholdSettings;
use App\Models\HouseholdTask;
use App\Models\McpActivityLog;
use App\Models\User;
use App\Services\Analytics\AnalyticsService;
use App\Services\Automations\AutomationRunner;
use App\Services\Notifications\NotificationService;
use App\Services\Reminders\ReminderService;
use App\Services\Shopping\ShoppingService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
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

Artisan::command('metricove:resume-reminder-emails', function (ReminderService $reminders): void {
    $this->info('Sent '.$reminders->sendResumedEmails().' emails for resumed reminders.');
})->purpose('Deliver pending emails once their reminders resume');
Schedule::command('metricove:resume-reminder-emails')->everyMinute()->withoutOverlapping();

Artisan::command('metricove:prune-reminders', function (ReminderService $reminders, NotificationService $notifications): void {
    $this->info('Pruned '.$reminders->prune().' expired reminders and '.$notifications->prune().' old notifications.');
})->purpose('Prune expired household reminder and notification inbox entries');
Schedule::command('metricove:prune-reminders')->daily()->withoutOverlapping();

Artisan::command('shopping:prune-deleted-items', function (ShoppingService $shopping): void {
    $this->info('Pruned '.$shopping->pruneDeletedItems().' deleted shopping items.');
})->purpose('Permanently remove shopping items deleted more than 30 days ago');
Schedule::command('shopping:prune-deleted-items')->daily()->withoutOverlapping();

Artisan::command('notifications:scan-tasks', function (NotificationService $notifications): void {
    HouseholdTask::query()->where('is_completed', false)->whereNotNull('due_at')->where('due_at', '<=', now()->addDay())
        ->with(['assignee', 'createdBy'])->chunkById(100, function ($tasks) use ($notifications): void {
            foreach ($tasks as $task) {
                // The assignee answers for a task; the creator only hears about unassigned ones.
                $recipient = $task->assignee ?? $task->createdBy;
                if ($recipient instanceof User) {
                    $notifications->notify($recipient, 'task_due', 'tasks', $task, 'Task due', [], 'task_due:'.$task->id.':'.$recipient->id.':'.$task->due_at?->format('Y-m-d'));
                }
            }
        });
})->purpose('Create permission-aware task due notifications');
Schedule::command('notifications:scan-tasks')->everyFifteenMinutes()->withoutOverlapping();

Artisan::command('analytics:send-monthly-digest', function (AnalyticsService $analytics): void {
    $period = now()->subMonthNoOverflow()->format('Y-m');
    User::query()->where('monthly_digest_enabled', true)->where('is_active', true)->orderBy('id')->chunkById(100, function ($users) use ($analytics, $period): void {
        foreach ($users as $user) {
            try {
                $report = $analytics->report($user, (int) substr($period, 0, 4), (int) substr($period, 5, 2));
            } catch (AuthorizationException|ModuleDisabled|ModuleNotFound) {
                continue;
            }
            if ($report['sections'] === []) {
                continue;
            }
            $claimed = DB::table('analytics_digest_deliveries')->insertOrIgnore(['user_id' => $user->id, 'period' => $period, 'sent_at' => now()]);
            if ($claimed === 1) {
                try {
                    Mail::to($user->email)->send(new AnalyticsMonthlyDigest($period, $report['sections']));
                } catch (Throwable $exception) {
                    DB::table('analytics_digest_deliveries')->where('user_id', $user->id)->where('period', $period)->delete();
                    throw $exception;
                }
            }
        }
    });
})->purpose('Send opted-in monthly analytics summaries');
Schedule::command('analytics:send-monthly-digest')->monthlyOn(1, '08:00')->withoutOverlapping();

Artisan::command('automations:scan', function (AutomationRunner $runner): void {
    $runner->scan();
})->purpose('Evaluate enabled household automations');
Schedule::command('automations:scan')->everyFifteenMinutes()->withoutOverlapping();
