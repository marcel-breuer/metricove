<?php

namespace Tests\Feature;

use App\Mail\NotificationMail;
use App\Models\HouseholdSettings;
use App\Models\HouseholdTask;
use App\Models\ModuleUserPermission;
use App\Models\Notification;
use App\Models\User;
use App\Services\Modules\ModuleManagementService;
use App\Services\Notifications\NotificationService;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class NotificationTest extends TestCase
{
    use RefreshDatabase;

    private int $sequence = 0;

    public function test_endpoints_require_authentication(): void
    {
        $this->getJson('/api/notifications')->assertUnauthorized();
        $this->getJson('/api/notifications/unread-count')->assertUnauthorized();
        $this->postJson('/api/notifications/read-all')->assertUnauthorized();
        $this->postJson('/api/notifications/1/read')->assertUnauthorized();
        $this->getJson('/api/notifications/preferences')->assertUnauthorized();
        $this->putJson('/api/notifications/preferences', ['preferences' => ['reminder' => 'off']])->assertUnauthorized();
    }

    public function test_assignee_is_notified_once_and_only_sees_their_own_safe_entries(): void
    {
        [$admin, $owner, $assignee, $other] = $this->household();
        $this->createTask($owner, $assignee);

        $list = $this->actingAs($assignee, 'web')->getJson('/api/notifications')->assertOk()
            ->assertJsonCount(1, 'notifications')->assertJsonPath('unread_count', 1)
            ->assertJsonPath('notifications.0.source', 'task_assigned')
            ->assertJsonPath('notifications.0.title_key', 'Task assigned')
            ->assertJsonPath('meta.total', 1);
        $this->assertSame(['id', 'source', 'module', 'title_key', 'title_params', 'subject_id', 'read_at', 'created_at'], array_keys($list->json('notifications.0')));

        // The actor is never notified about their own change; other members see nothing.
        $this->actingAs($owner, 'web')->getJson('/api/notifications/unread-count')->assertOk()->assertJsonPath('unread_count', 0);
        $this->actingAs($other, 'web')->getJson('/api/notifications')->assertOk()->assertJsonCount(0, 'notifications');

        $id = (int) $list->json('notifications.0.id');
        $this->actingAs($other, 'web')->postJson("/api/notifications/{$id}/read")->assertNotFound();
        $this->actingAs($assignee, 'web')->postJson("/api/notifications/{$id}/read")->assertOk();
        $this->actingAs($assignee, 'web')->getJson('/api/notifications/unread-count')->assertJsonPath('unread_count', 0);
        $this->assertNotNull(Notification::query()->findOrFail($id)->read_at);
    }

    public function test_read_all_only_touches_the_callers_visible_notifications(): void
    {
        [$admin, $owner, $assignee, $other] = $this->household();
        $this->createTask($owner, $assignee);
        $this->createTask($owner, $assignee, 'Second task');
        $this->createTask($owner, $other, 'Other task');

        $this->actingAs($assignee, 'web')->getJson('/api/notifications/unread-count')->assertJsonPath('unread_count', 2);
        $this->actingAs($assignee, 'web')->postJson('/api/notifications/read-all')->assertOk()->assertJsonPath('updated', 2);
        $this->actingAs($assignee, 'web')->getJson('/api/notifications/unread-count')->assertJsonPath('unread_count', 0);
        $this->actingAs($other, 'web')->getJson('/api/notifications/unread-count')->assertJsonPath('unread_count', 1);
    }

    public function test_reassignment_notifies_the_new_assignee_once_and_edits_without_assignee_change_do_not(): void
    {
        [$admin, $owner, $assignee, $other] = $this->household();
        $taskId = $this->createTask($owner, $assignee);

        $this->actingAs($owner, 'web')->patchJson("/api/tasks/{$taskId}", ['expected_version' => 1, 'title' => 'Renamed'])->assertOk();
        $this->assertSame(1, Notification::query()->where('source', 'task_assigned')->count());

        $this->actingAs($owner, 'web')->patchJson("/api/tasks/{$taskId}", ['expected_version' => 2, 'assignee_id' => $other->id])->assertOk();
        $this->assertSame(1, Notification::query()->where('member_id', $other->id)->count());
        $this->actingAs($other, 'web')->getJson('/api/notifications')->assertJsonCount(1, 'notifications');

        // Reassigning back to the owner (the actor) creates nothing for the actor.
        $this->actingAs($owner, 'web')->patchJson("/api/tasks/{$taskId}", ['expected_version' => 3, 'assignee_id' => $owner->id])->assertOk();
        $this->assertSame(0, Notification::query()->where('member_id', $owner->id)->count());
    }

    public function test_channel_preferences_control_rows_and_email_delivery(): void
    {
        Mail::fake();
        [$admin, $owner, $assignee] = $this->household();
        $service = app(NotificationService::class);

        $service->updatePreferences($assignee, ['task_assigned' => 'off']);
        $this->createTask($owner, $assignee, 'Off');
        $this->assertSame(0, Notification::query()->count());
        Mail::assertNothingSent();

        $service->updatePreferences($assignee, ['task_assigned' => 'email']);
        $this->createTask($owner, $assignee, 'Email only');
        $this->actingAs($assignee, 'web')->getJson('/api/notifications')->assertOk()->assertJsonCount(0, 'notifications');
        $this->actingAs($assignee, 'web')->getJson('/api/notifications/unread-count')->assertJsonPath('unread_count', 0);
        Mail::assertSent(NotificationMail::class, 1);

        $service->updatePreferences($assignee, ['task_assigned' => 'both']);
        $this->createTask($owner, $assignee, 'Both');
        // The email-only entry stays out of the inbox even after switching channels.
        $this->actingAs($assignee, 'web')->getJson('/api/notifications')->assertJsonCount(1, 'notifications');
        Mail::assertSent(NotificationMail::class, 2);

        $service->updatePreferences($assignee, ['task_assigned' => 'in_app']);
        $this->createTask($owner, $assignee, 'In app');
        $this->actingAs($assignee, 'web')->getJson('/api/notifications')->assertJsonCount(2, 'notifications');
        Mail::assertSent(NotificationMail::class, 2);
    }

    public function test_preferences_endpoint_validates_sources_and_channels(): void
    {
        [$admin, $owner] = $this->household();

        $this->actingAs($owner, 'web')->getJson('/api/notifications/preferences')->assertOk()
            ->assertJsonPath('preferences.reminder', 'in_app')->assertJsonPath('preferences.mcp_approval', 'in_app');
        $this->actingAs($owner, 'web')->putJson('/api/notifications/preferences', ['preferences' => ['task_due' => 'both']])
            ->assertOk()->assertJsonPath('preferences.task_due', 'both');
        $this->actingAs($owner, 'web')->putJson('/api/notifications/preferences', ['preferences' => ['task_due' => 'sms']])->assertUnprocessable();
        $this->actingAs($owner, 'web')->putJson('/api/notifications/preferences', ['preferences' => ['nonsense' => 'off']])->assertUnprocessable();
        $this->actingAs($owner, 'web')->putJson('/api/notifications/preferences', [])->assertUnprocessable();
        $this->actingAs($owner, 'web')->getJson('/api/notifications/preferences')->assertJsonPath('preferences.task_due', 'both');
    }

    public function test_entries_disappear_when_access_is_lost_or_the_module_is_disabled(): void
    {
        [$admin, $owner, $assignee] = $this->household();
        $this->createTask($owner, $assignee);
        $id = (int) Notification::query()->value('id');
        $this->actingAs($assignee, 'web')->getJson('/api/notifications')->assertJsonCount(1, 'notifications');

        ModuleUserPermission::query()->updateOrCreate(['user_id' => $assignee->id, 'module_key' => 'tasks'], [
            'can_view' => false, 'can_create' => false, 'can_edit' => false, 'can_manage' => false,
        ]);
        $this->actingAs($assignee, 'web')->getJson('/api/notifications')->assertOk()->assertJsonCount(0, 'notifications');
        $this->actingAs($assignee, 'web')->getJson('/api/notifications/unread-count')->assertJsonPath('unread_count', 0);
        $this->actingAs($assignee, 'web')->postJson("/api/notifications/{$id}/read")->assertNotFound();

        ModuleUserPermission::query()->where('user_id', $assignee->id)->where('module_key', 'tasks')->update(['can_view' => true]);
        $this->actingAs($assignee, 'web')->getJson('/api/notifications')->assertJsonCount(1, 'notifications');

        app(ModuleManagementService::class)->setEnabled($admin, 'tasks', false);
        $this->actingAs($assignee, 'web')->getJson('/api/notifications')->assertOk()->assertJsonCount(0, 'notifications');
        $this->actingAs($assignee, 'web')->postJson('/api/notifications/read-all')->assertOk()->assertJsonPath('updated', 0);
    }

    public function test_due_scan_notifies_the_assignee_or_the_creator_once_and_skips_completed_tasks(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-10-24 08:00:00'));
        [$admin, $owner, $assignee] = $this->household();
        $assigned = $this->createTask($owner, $assignee, 'Assigned', '2026-10-24T20:00:00Z');
        $unassigned = $this->postTask($owner, ['title' => 'Mine', 'due_at' => '2026-10-24T21:00:00Z']);
        $later = $this->postTask($owner, ['title' => 'Later', 'due_at' => '2026-11-30T21:00:00Z']);
        $done = $this->postTask($owner, ['title' => 'Done', 'due_at' => '2026-10-24T22:00:00Z']);
        $this->actingAs($owner, 'web')->postJson("/api/tasks/{$done}/complete", ['expected_version' => 1])->assertOk();

        Artisan::call('notifications:scan-tasks');
        Artisan::call('notifications:scan-tasks');

        $this->assertSame(['task_assigned', 'task_due'], Notification::query()->where('member_id', $assignee->id)->orderBy('source')->pluck('source')->all());
        $this->assertSame(['task_due'], Notification::query()->where('member_id', $owner->id)->pluck('source')->all());
        $this->assertSame(0, Notification::query()->where('subject_id', (string) $later)->count());
        $this->assertSame(0, Notification::query()->where('subject_id', (string) $done)->count());
        $this->assertSame(1, Notification::query()->where('subject_id', (string) $unassigned)->count());
        $this->assertSame(2, Notification::query()->where('subject_id', (string) $assigned)->count());
    }

    public function test_list_is_paginated_and_never_contains_null_entries(): void
    {
        [$admin, $owner, $assignee] = $this->household();
        $taskId = $this->createTask($owner, $assignee);
        $task = HouseholdTask::query()->findOrFail($taskId);
        foreach (range(1, 30) as $number) {
            Notification::query()->create([
                'member_id' => $assignee->id, 'source' => 'task_due', 'module' => 'tasks', 'subject_type' => $task->getMorphClass(),
                'subject_id' => $task->id, 'title_key' => 'Task due', 'title_params' => [], 'dedupe_key' => "bulk:{$number}",
            ]);
        }

        $first = $this->actingAs($assignee, 'web')->getJson('/api/notifications')->assertOk()
            ->assertJsonCount(30, 'notifications')->assertJsonPath('meta.last_page', 2)->assertJsonPath('meta.total', 31);
        $this->assertNotContains(null, $first->json('notifications'));
        $this->actingAs($assignee, 'web')->getJson('/api/notifications?page=2')->assertOk()->assertJsonCount(1, 'notifications');
    }

    public function test_notifications_for_deleted_subjects_are_hidden_and_unknown_sources_are_ignored(): void
    {
        [$admin, $owner, $assignee] = $this->household();
        $taskId = $this->createTask($owner, $assignee);
        HouseholdTask::query()->whereKey($taskId)->delete();

        $this->actingAs($assignee, 'web')->getJson('/api/notifications')->assertOk()->assertJsonCount(0, 'notifications');

        app(NotificationService::class)->notify($assignee, 'bogus', 'tasks', null, 'Task due', [], 'bogus:1');
        $this->assertSame(1, Notification::query()->count());
    }

    public function test_unread_count_runs_the_same_queries_for_one_and_many_notifications(): void
    {
        [$admin, $owner, $assignee] = $this->household();
        $count = function () use ($assignee): int {
            DB::flushQueryLog();
            DB::enableQueryLog();
            app(NotificationService::class)->unreadCount($assignee);
            DB::disableQueryLog();

            return count(DB::getQueryLog());
        };

        $this->createTask($owner, $assignee);
        $one = $count();
        foreach (range(2, 12) as $number) {
            $this->createTask($owner, $assignee, "Task {$number}");
        }

        $this->assertSame($one, $count());
        $this->assertSame(12, app(NotificationService::class)->unreadCount($assignee));
    }

    public function test_prune_removes_read_entries_after_30_days_and_everything_after_90(): void
    {
        [$admin, $owner, $assignee] = $this->household();
        $this->createTask($owner, $assignee);
        $base = Notification::query()->firstOrFail();
        $make = function (string $key, int $age, bool $read) use ($assignee, $base): void {
            $row = Notification::query()->create([
                'member_id' => $assignee->id, 'source' => 'task_due', 'module' => 'tasks', 'subject_type' => $base->subject_type,
                'subject_id' => $base->subject_id, 'title_key' => 'Task due', 'title_params' => [], 'dedupe_key' => $key,
                'read_at' => $read ? now() : null,
            ]);
            $row->forceFill(['created_at' => now()->subDays($age)])->save();
        };
        $make('old-read', 40, true);
        $make('recent-read', 10, true);
        $make('old-unread', 60, false);
        $make('ancient-unread', 100, false);

        $this->assertSame(2, app(NotificationService::class)->prune());
        $this->assertEqualsCanonicalizing(
            [$base->dedupe_key, 'recent-read', 'old-unread'],
            Notification::query()->pluck('dedupe_key')->all(),
        );
    }

    /** @return array{0: User, 1: User, 2: User, 3: User} */
    private function household(): array
    {
        HouseholdSettings::query()->whereKey(1)->update(['setup_completed_at' => now()]);
        $members = [$this->member(true), $this->member(), $this->member(), $this->member()];
        // Enabling after the members exist grants them the module defaults.
        app(ModuleManagementService::class)->setEnabled($members[0], 'tasks', true);

        return $members;
    }

    private function member(bool $admin = false): User
    {
        $this->sequence++;

        return User::factory()->create([
            'name' => 'Notification Member '.$this->sequence,
            'email' => 'notify-'.$this->sequence.'@example.test',
            'is_admin' => $admin,
            'is_active' => true,
        ]);
    }

    private function createTask(User $actor, User $assignee, string $title = 'Clean the garage', string $dueAt = '2026-12-31T09:00:00Z'): int
    {
        return $this->postTask($actor, ['title' => $title, 'assignee_id' => $assignee->id, 'due_at' => $dueAt]);
    }

    /** @param array<string, mixed> $data */
    private function postTask(User $actor, array $data): int
    {
        return (int) $this->actingAs($actor, 'web')->postJson('/api/tasks', $data + ['priority' => 'medium', 'timezone' => 'UTC'])
            ->assertCreated()->json('task.id');
    }
}
