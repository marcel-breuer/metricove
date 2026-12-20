<?php

namespace Tests\Feature;

use App\Mail\UpcomingReminderMail;
use App\Models\HouseholdReminder;
use App\Models\HouseholdSettings;
use App\Models\HouseholdTaskChecklistItem;
use App\Models\HouseholdTaskChecklistOccurrence;
use App\Models\ModuleUserPermission;
use App\Models\Notification;
use App\Models\User;
use App\Models\UtilityMeter;
use App\Models\Vehicle;
use App\Models\VehicleInsurancePolicy;
use App\Models\VehicleMaintenanceRecord;
use App\Services\Modules\ModuleManagementService;
use App\Services\Notifications\NotificationService;
use App\Services\Reminders\ReminderService;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use RuntimeException;
use Tests\TestCase;

class ReminderModuleTest extends TestCase
{
    use RefreshDatabase;

    public function test_low_stock_reminders_honor_the_pantry_preference_and_private_visibility_then_disappear(): void
    {
        [$admin, $owner, $viewer] = $this->members();
        ModuleUserPermission::query()->updateOrCreate(['user_id' => $admin->id, 'module_key' => 'pantry'], [
            'can_view' => true, 'can_create' => true, 'can_edit' => true, 'can_manage' => true,
        ]);
        ModuleUserPermission::query()->updateOrCreate(['user_id' => $owner->id, 'module_key' => 'pantry'], [
            'can_view' => true, 'can_create' => true, 'can_edit' => true, 'can_manage' => false,
        ]);
        ModuleUserPermission::query()->updateOrCreate(['user_id' => $viewer->id, 'module_key' => 'pantry'], [
            'can_view' => true, 'can_create' => false, 'can_edit' => false, 'can_manage' => false,
        ]);
        app(ModuleManagementService::class)->setEnabled($admin, 'pantry', true);
        $this->travelTo(CarbonImmutable::parse('2026-12-08 08:00:00'));
        $itemId = (int) $this->actingAs($owner, 'web')->postJson('/api/pantry', [
            'name' => 'Coffee', 'quantity' => '0.500', 'min_quantity' => '1', 'unit' => 'kg', 'visibility' => 'private',
        ])->assertCreated()->json('item.id');

        $service = app(ReminderService::class);
        $service->updatePreferences($owner, ['sources' => ['pantry' => false]]);
        $this->assertSame(['created' => 0, 'sent' => 0], $service->generate());
        $service->updatePreferences($owner, ['sources' => ['pantry' => true]]);
        $this->assertSame(['created' => 1, 'sent' => 0], $service->generate());

        $this->actingAs($owner, 'web')->getJson('/api/reminders')->assertOk()
            ->assertJsonCount(1, 'reminders')->assertJsonPath('reminders.0.title', 'Pantry low stock · Coffee');
        $this->actingAs($viewer, 'web')->getJson('/api/reminders')->assertOk()->assertJsonCount(0, 'reminders');
        $this->actingAs($admin, 'web')->getJson('/api/reminders')->assertOk()->assertJsonCount(0, 'reminders');

        $this->actingAs($owner, 'web')->postJson("/api/pantry/{$itemId}/adjustments", [
            'expected_version' => 1, 'quantity_delta' => '0.500',
        ])->assertOk()->assertJsonPath('item.is_low_stock', false);
        $this->actingAs($owner, 'web')->getJson('/api/reminders')->assertOk()->assertJsonCount(0, 'reminders');
        $this->assertDatabaseMissing('household_reminders', ['source_type' => 'pantry_low_stock', 'source_id' => $itemId]);
    }

    public function test_low_stock_reminder_fires_again_after_dismissal_and_a_new_drop(): void
    {
        [$admin, $owner] = $this->members();
        ModuleUserPermission::query()->updateOrCreate(['user_id' => $owner->id, 'module_key' => 'pantry'], [
            'can_view' => true, 'can_create' => true, 'can_edit' => true, 'can_manage' => false,
        ]);
        app(ModuleManagementService::class)->setEnabled($admin, 'pantry', true);
        $this->travelTo(CarbonImmutable::parse('2026-12-08 08:00:00'));
        $itemId = (int) $this->actingAs($owner, 'web')->postJson('/api/pantry', [
            'name' => 'Tea', 'quantity' => '0.500', 'min_quantity' => '1', 'unit' => 'kg', 'visibility' => 'private',
        ])->assertCreated()->json('item.id');
        $service = app(ReminderService::class);
        $service->updatePreferences($owner, ['sources' => ['pantry' => true]]);
        $this->assertSame(['created' => 1, 'sent' => 0], $service->generate());
        $reminderId = $this->actingAs($owner, 'web')->getJson('/api/reminders')->json('reminders.0.id');
        $this->actingAs($owner, 'web')->patchJson("/api/reminders/{$reminderId}", ['action' => 'dismiss'])->assertOk();

        $this->actingAs($owner, 'web')->postJson("/api/pantry/{$itemId}/adjustments", ['expected_version' => 1, 'quantity_delta' => '1.000'])->assertOk();
        $service->generate();
        $this->actingAs($owner, 'web')->postJson("/api/pantry/{$itemId}/adjustments", ['expected_version' => 2, 'quantity_delta' => '-1.000'])->assertOk();

        $this->assertSame(['created' => 1, 'sent' => 0], $service->generate());
        $this->actingAs($owner, 'web')->getJson('/api/reminders')->assertOk()->assertJsonCount(1, 'reminders');
    }

    public function test_generates_idempotent_permission_scoped_reminders_and_sends_only_opted_in_email(): void
    {
        [$admin, $owner, $viewer] = $this->members();
        $this->enableSources($admin);
        $this->travelTo(CarbonImmutable::parse('2026-10-24 08:00:00'));
        $this->createUpcomingSources($owner);
        Mail::fake();

        $reminders = app(ReminderService::class);
        $reminders->updatePreferences($owner, ['email_enabled' => true, 'lead_days' => 7]);
        $reminders->updatePreferences($viewer, ['lead_days' => 7]);

        $this->assertSame(['created' => 3, 'sent' => 3], $reminders->generate());
        $this->assertSame(['created' => 0, 'sent' => 0], $reminders->generate());
        Mail::assertSent(UpcomingReminderMail::class, 3);
        Mail::assertSent(UpcomingReminderMail::class, fn (UpcomingReminderMail $mail): bool => $mail->hasTo($owner->email));
        Mail::assertNotSent(UpcomingReminderMail::class, fn (UpcomingReminderMail $mail): bool => $mail->hasTo($viewer->email));

        $this->actingAs($owner, 'web')->getJson('/api/reminders')->assertOk()
            ->assertJsonCount(3, 'reminders')->assertJsonPath('unread_count', 3);
        $this->actingAs($viewer, 'web')->getJson('/api/reminders')->assertOk()
            ->assertJsonCount(0, 'reminders');
        $this->actingAs($admin, 'web')->getJson('/api/reminders')->assertOk()->assertJsonCount(0, 'reminders');

        $ownerReminder = HouseholdReminder::query()->where('recipient_user_id', $owner->id)->firstOrFail();
        $this->actingAs($owner, 'web')->patchJson('/api/reminders/'.$ownerReminder->id, ['action' => 'read'])
            ->assertOk();
        $this->actingAs($owner, 'web')->getJson('/api/reminders')->assertOk()
            ->assertJsonPath('reminders.0.is_read', true)->assertJsonPath('unread_count', 2);
    }

    public function test_member_can_disable_a_source_and_disabled_source_module_removes_its_reminders(): void
    {
        [$admin, $owner] = $this->members();
        $this->enableSources($admin);
        $this->travelTo(CarbonImmutable::parse('2026-10-24 08:00:00'));
        $this->createUpcomingSources($owner);
        $service = app(ReminderService::class);
        $service->updatePreferences($owner, ['sources' => ['vehicles' => false], 'lead_days' => 7]);
        $service->generate();
        $this->actingAs($owner, 'web')->getJson('/api/reminders')->assertOk()
            ->assertJsonCount(1, 'reminders');

        app(ModuleManagementService::class)->setEnabled($admin, 'utilities', false);
        $this->actingAs($owner, 'web')->getJson('/api/reminders')->assertOk()
            ->assertJsonCount(0, 'reminders')->assertJsonMissing(['source_module' => 'utilities']);
        $this->assertDatabaseMissing('household_reminders', ['recipient_user_id' => $owner->id, 'source_module' => 'utilities']);
    }

    public function test_prune_removes_only_old_past_due_rows_and_keeps_dismissed_rows_in_their_window(): void
    {
        [$admin, $owner] = $this->members();
        $this->enableSources($admin);
        $this->travelTo(CarbonImmutable::parse('2026-10-24 08:00:00'));
        $this->createUpcomingSources($owner);
        $service = app(ReminderService::class);
        $service->updatePreferences($owner, ['lead_days' => 7]);
        $service->generate();

        $first = HouseholdReminder::query()->where('recipient_user_id', $owner->id)->orderBy('id')->first();
        $first->update(['dismissed_at' => now()]);
        $this->assertSame(0, $service->prune(), 'Fresh rows, dismissed or not, must stay so generate() cannot resurrect them.');

        HouseholdReminder::query()->where('recipient_user_id', $owner->id)
            ->update(['created_at' => now()->subDays(91), 'due_on' => now()->subDays(1)->toDateString()]);
        $this->assertSame(3, $service->prune());
    }

    public function test_notification_preferences_are_member_scoped_and_validated(): void
    {
        [$admin, $member] = $this->members();
        $service = app(NotificationService::class);
        $this->assertSame('in_app', $service->preferences($member)['reminder']);
        $service->updatePreferences($member, ['reminder' => 'both', 'task_due' => 'off']);
        $this->assertSame('both', $service->preferences($member)['reminder']);
        $this->assertSame('off', $service->preferences($member)['task_due']);
        $this->assertSame('in_app', $service->preferences($admin)['reminder']);
    }

    public function test_ambiguous_email_success_is_not_retried_when_delivery_marker_fails(): void
    {
        [$admin, $owner] = $this->members();
        $this->enableSources($admin);
        $this->travelTo(CarbonImmutable::parse('2026-10-24 08:00:00'));
        $this->createUpcomingSources($owner);
        $service = app(ReminderService::class);
        $service->updatePreferences($owner, [
            'email_enabled' => true,
            'lead_days' => 3,
            'sources' => ['utilities' => false],
        ]);
        Mail::fake();

        $failAfterSend = true;
        HouseholdReminder::saving(function (HouseholdReminder $reminder) use (&$failAfterSend): void {
            if ($failAfterSend && $reminder->emailed_at !== null) {
                $failAfterSend = false;
                throw new RuntimeException('Simulated failure after SMTP accepted the message.');
            }
        });

        try {
            $service->generate();
            $this->fail('The simulated delivery-marker failure should escape the scheduler run.');
        } catch (RuntimeException $exception) {
            $this->assertSame('Simulated failure after SMTP accepted the message.', $exception->getMessage());
        }

        Mail::assertSent(UpcomingReminderMail::class, 1);
        $reminder = HouseholdReminder::query()->where('recipient_user_id', $owner->id)->firstOrFail();
        $this->assertNotNull($reminder->email_claimed_at);
        $this->assertNull($reminder->emailed_at);

        $this->assertSame(['created' => 0, 'sent' => 0], $service->generate());
        Mail::assertSent(UpcomingReminderMail::class, 1);
    }

    public function test_pending_reminder_follows_email_opt_in_changed_after_creation(): void
    {
        [$admin, $owner] = $this->members();
        $this->enableSources($admin);
        $this->travelTo(CarbonImmutable::parse('2026-10-24 08:00:00'));
        $this->createUpcomingSources($owner);
        $service = app(ReminderService::class);
        $service->updatePreferences($owner, [
            'lead_days' => 3,
            'sources' => ['vehicles' => true, 'utilities' => false],
        ]);
        Mail::fake();

        $this->assertSame(['created' => 1, 'sent' => 0], $service->generate());
        $reminder = HouseholdReminder::query()->where('recipient_user_id', $owner->id)->firstOrFail();
        $this->assertFalse($reminder->email_requested);
        Mail::assertNothingSent();

        $service->updatePreferences($owner, ['email_enabled' => true]);

        $this->assertSame(['created' => 0, 'sent' => 1], $service->generate());
        $this->assertSame(['created' => 0, 'sent' => 0], $service->generate());
        Mail::assertSent(UpcomingReminderMail::class, 1);
        $this->assertNotNull($reminder->fresh()->emailed_at);
    }

    public function test_snooze_suppresses_the_inbox_notification_and_pending_email_until_the_deadline(): void
    {
        [$admin, $owner] = $this->members();
        $this->enableSources($admin);
        $this->travelTo(CarbonImmutable::parse('2026-10-24 08:00:00'));
        $this->createUpcomingSources($owner);
        $service = app(ReminderService::class);
        $service->updatePreferences($owner, ['sources' => ['utilities' => false]]);
        Mail::fake();
        $this->assertSame(['created' => 1, 'sent' => 0], $service->generate());
        $reminder = HouseholdReminder::query()->where('recipient_user_id', $owner->id)->firstOrFail();
        $url = '/api/reminders/'.$reminder->id;
        $until = now()->addWeek();
        $snooze = ['action' => 'snooze', 'until' => $until->toISOString()];

        $this->actingAs($admin, 'web')->patchJson($url, $snooze)->assertNotFound();
        $this->getJson('/api/reminders?include_snoozed=1')->assertOk()->assertJsonCount(0, 'snoozed_reminders');
        $this->actingAs($owner, 'web')->getJson('/api/notifications/unread-count')->assertOk()->assertJsonPath('unread_count', 1);
        $this->patchJson($url, ['action' => 'snooze'])->assertUnprocessable()->assertJsonValidationErrors('until');
        $this->patchJson($url, $snooze)->assertOk()->assertJsonPath('snoozed_until', $until->toISOString());
        $this->getJson('/api/reminders')->assertOk()->assertJsonCount(0, 'reminders')->assertJsonMissingPath('snoozed_reminders');
        $this->getJson('/api/reminders?include_snoozed=1')->assertOk()->assertJsonPath('unread_count', 0)
            ->assertJsonPath('snoozed_reminders.0.id', $reminder->id)
            ->assertJsonPath('snoozed_reminders.0.snoozed_until', $until->toISOString());
        $this->getJson('/api/notifications/unread-count')->assertOk()->assertJsonPath('unread_count', 0);

        Notification::query()->where('dedupe_key', 'reminder:'.$reminder->id)->update(['created_at' => now()->subDays(91)]);
        $this->assertSame(0, app(NotificationService::class)->prune());

        $service->updatePreferences($owner, ['email_enabled' => true]);
        $this->assertSame(['created' => 0, 'sent' => 0], $service->generate());
        $this->travelTo($until->copy()->subSecond());
        $this->assertSame(0, $service->sendResumedEmails());
        Mail::assertNothingSent();

        $this->travelTo($until);
        $this->getJson('/api/reminders?include_snoozed=1')->assertOk()->assertJsonPath('unread_count', 1)
            ->assertJsonPath('reminders.0.id', $reminder->id)->assertJsonCount(0, 'snoozed_reminders');
        $this->getJson('/api/notifications/unread-count')->assertOk()->assertJsonPath('unread_count', 1);
        $this->assertSame(1, $service->sendResumedEmails());
        $this->assertSame(0, $service->sendResumedEmails());
        Mail::assertSent(UpcomingReminderMail::class, 1);
    }

    public function test_preferences_are_member_scoped_and_validated(): void
    {
        [$admin, $owner, $other] = $this->members();
        $this->enableSources($admin);

        $this->actingAs($owner, 'web')->getJson('/api/reminders/preferences')->assertOk()
            ->assertJsonPath('preferences.email_enabled', false)
            ->assertJsonPath('preferences.lead_days', 3)
            ->assertJsonMissingPath('preferences.sources.finance');
        $this->actingAs($owner, 'web')->patchJson('/api/reminders/preferences', [
            'email_enabled' => true,
            'lead_days' => 10,
        ])->assertOk()->assertJsonPath('preferences.email_enabled', true)
            ->assertJsonPath('preferences.lead_days', 10)
            ->assertJsonPath('preferences.sources', [
                'vehicles' => true,
                'utilities' => true,
                'pantry' => true,
                'tasks' => true,
            ]);
        $this->actingAs($owner, 'web')->patchJson('/api/reminders/preferences', ['lead_days' => 31])
            ->assertUnprocessable()->assertJsonValidationErrors('lead_days');
        $this->actingAs($other, 'web')->getJson('/api/reminders/preferences')->assertOk()
            ->assertJsonPath('preferences.email_enabled', false)
            ->assertJsonPath('preferences.lead_days', 3)
            ->assertJsonMissingPath('preferences.sources.finance');
    }

    public function test_task_checklist_reminders_use_local_due_time_optional_lead_and_daily_repeats_until_completed(): void
    {
        [$admin, $owner] = $this->members();
        $this->enableSources($admin);
        $this->travelTo(CarbonImmutable::parse('2026-10-29T07:45:00Z'));
        $taskId = (int) $this->actingAs($admin, 'web')->postJson('/api/tasks', [
            'title' => 'Change tire', 'visibility' => 'household', 'assignee_id' => $owner->id,
            'priority' => 'medium', 'timezone' => 'Europe/Berlin', 'due_at' => '2026-10-29T08:00:00Z',
        ])->assertCreated()->json('task.id');
        $item = $this->actingAs($admin, 'web')->postJson("/api/tasks/{$taskId}/checklist-items", [
            'title' => 'Check pressure', 'due_at' => '2026-10-29T10:00:00+02:00',
            'reminder_lead_minutes' => 15, 'expected_version' => 1,
        ])->assertCreated();
        $itemId = (int) $item->json('task.checklist_items.0.id');
        $occurrenceId = HouseholdTaskChecklistOccurrence::query()->where('checklist_item_id', $itemId)->value('id');
        $this->assertNotNull($occurrenceId);

        $service = app(ReminderService::class);
        $service->updatePreferences($owner, ['email_enabled' => true]);
        Mail::fake();
        $this->assertSame(['created' => 1, 'sent' => 1], $service->generateTaskReminders());
        $this->assertSame(['created' => 0, 'sent' => 0], $service->generateTaskReminders());
        $this->actingAs($owner, 'web')->getJson('/api/reminders')->assertOk()
            ->assertJsonCount(1, 'reminders')->assertJsonPath('reminders.0.source_module', 'tasks')
            ->assertJsonPath('reminders.0.title', 'Task · Change tire · Check pressure is due')
            ->assertJsonPath('reminders.0.due_on', '2026-10-29')
            ->assertJsonPath('reminders.0.href', "/modules/tasks#task-{$taskId}-checklist-item-{$itemId}");
        Mail::assertSent(UpcomingReminderMail::class, 1);

        $this->travelTo(CarbonImmutable::parse('2026-10-29T08:00:00Z'));
        $this->assertSame(['created' => 1, 'sent' => 1], $service->generateTaskReminders());
        $this->travelTo(CarbonImmutable::parse('2026-10-30T08:01:00Z'));
        $this->assertSame(['created' => 1, 'sent' => 1], $service->generateTaskReminders());
        $this->assertSame(['created' => 0, 'sent' => 0], $service->generateTaskReminders());
        Mail::assertSent(UpcomingReminderMail::class, 3);
        $this->assertDatabaseCount('household_reminders', 3);

        $this->actingAs($owner, 'web')->patchJson("/api/tasks/{$taskId}/checklist-items/{$itemId}/completion", [
            'completed' => true, 'expected_version' => 2,
        ])->assertOk()->assertJsonPath('task.is_completed', true);
        $this->travelTo(CarbonImmutable::parse('2026-10-31T08:01:00Z'));
        $this->assertSame(['created' => 0, 'sent' => 0], $service->generateTaskReminders());
        $this->assertSame(3, HouseholdReminder::query()->count());
        $this->assertSame(0, HouseholdTaskChecklistItem::query()->whereKey($itemId)->where('reminder_lead_minutes', 0)->count());
    }

    /** @return list<User> */
    private function members(): array
    {
        HouseholdSettings::query()->whereKey(1)->update(['setup_completed_at' => now()]);

        return [
            User::factory()->create(['name' => 'Reminder Admin', 'email' => 'reminders-admin@example.test', 'is_admin' => true, 'is_active' => true]),
            User::factory()->create(['name' => 'Reminder Owner', 'email' => 'reminders-owner@example.test', 'is_admin' => false, 'is_active' => true]),
            User::factory()->create(['name' => 'Reminder Viewer', 'email' => 'reminders-viewer@example.test', 'is_admin' => false, 'is_active' => true]),
        ];
    }

    private function enableSources(User $admin): void
    {
        foreach (['vehicles', 'utilities', 'tasks'] as $module) {
            app(ModuleManagementService::class)->setEnabled($admin, $module, true);
        }
    }

    private function createUpcomingSources(User $owner): void
    {
        $vehicle = Vehicle::query()->create([
            'owner_user_id' => $owner->id,
            'created_by_user_id' => $owner->id,
            'name' => 'Private car',
            'make' => 'Example',
            'model' => 'One',
            'model_year' => 2022,
            'fuel_type' => 'petrol',
            'odometer_unit' => 'km',
            'description' => null,
            'is_private' => true,
        ]);
        VehicleInsurancePolicy::query()->create([
            'vehicle_id' => $vehicle->id,
            'owner_user_id' => $owner->id,
            'created_by_user_id' => $owner->id,
            'is_private' => true,
            'provider' => 'Private insurer',
            'coverage_type' => 'liability',
            'valid_from' => '2026-01-01',
            'valid_until' => '2026-10-27',
            'note' => null,
        ]);
        VehicleMaintenanceRecord::query()->create([
            'vehicle_id' => $vehicle->id,
            'owner_user_id' => $owner->id,
            'created_by_user_id' => $owner->id,
            'is_private' => true,
            'title' => 'Annual service',
            'service_type' => 'service',
            'occurred_on' => '2026-01-10',
            'next_due_on' => '2026-10-28',
            'odometer_value' => null,
            'note' => null,
        ]);

        $meter = UtilityMeter::query()->create([
            'owner_user_id' => $owner->id,
            'created_by_user_id' => $owner->id,
            'name' => 'Private meter',
            'meter_type' => 'electricity',
            'unit' => 'kWh',
            'description' => null,
            'is_private' => true,
            'alert_threshold' => '5.000000',
        ]);
        $meter->readings()->createMany([
            ['owner_user_id' => $owner->id, 'created_by_user_id' => $owner->id, 'is_private' => true, 'reading_date' => '2026-10-01', 'value' => '100.000000'],
            ['owner_user_id' => $owner->id, 'created_by_user_id' => $owner->id, 'is_private' => true, 'reading_date' => '2026-10-20', 'value' => '120.000000'],
        ]);

    }
}
