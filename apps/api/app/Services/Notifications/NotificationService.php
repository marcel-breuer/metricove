<?php

namespace App\Services\Notifications;

use App\Enums\ModuleCapability;
use App\Exceptions\ModuleDisabled;
use App\Exceptions\ModuleNotFound;
use App\Mail\NotificationMail;
use App\Models\HouseholdReminder;
use App\Models\Notification;
use App\Models\User;
use App\Services\Modules\ModuleAccessService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

class NotificationService
{
    private const SOURCES = ['reminder', 'task_due', 'task_assigned', 'mcp_approval'];

    /** Reminder emails keep their own opt-in and delivery path in ReminderService. */
    private const EMAIL_SOURCES = ['task_due', 'task_assigned', 'mcp_approval'];

    public function __construct(private readonly ModuleAccessService $access) {}

    /** @return array<string, string> */
    public function preferences(User $member): array
    {
        $saved = $member->getAttribute('notification_preferences');
        $saved = is_array($saved) ? $saved : [];
        $values = [];
        foreach (self::SOURCES as $source) {
            $value = $saved[$source] ?? null;
            $values[$source] = is_string($value) && in_array($value, ['in_app', 'email', 'both', 'off'], true) ? $value : 'in_app';
        }

        return $values;
    }

    /** @param array<string, mixed> $preferences
     * @return array<string, string>
     */
    public function updatePreferences(User $member, array $preferences): array
    {
        $current = $this->preferences($member);
        foreach ($preferences as $source => $value) {
            if (! in_array($source, self::SOURCES, true) || ! is_string($value) || ! in_array($value, ['in_app', 'email', 'both', 'off'], true)) {
                throw ValidationException::withMessages(['preferences' => 'Notification preferences contain an unsupported source or channel.']);
            }
            $current[$source] = $value;
        }
        $member->forceFill(['notification_preferences' => $current])->save();

        return $current;
    }

    /** @return LengthAwarePaginator<Notification> */
    public function index(User $member, bool $unreadOnly = false): LengthAwarePaginator
    {
        $query = Notification::query()->where('member_id', $member->id)->latest('created_at');
        if ($unreadOnly) {
            $query->whereNull('read_at');
        }

        $visible = $this->visible($member, $query->get());
        $page = max(1, LengthAwarePaginator::resolveCurrentPage());

        return new LengthAwarePaginator($visible->forPage($page, 30)->values(), $visible->count(), 30, $page, ['path' => LengthAwarePaginator::resolveCurrentPath()]);
    }

    public function unreadCount(User $member): int
    {
        return $this->visible($member, Notification::query()->where('member_id', $member->id)->whereNull('read_at')->get())->count();
    }

    public function read(User $member, int $id): void
    {
        $notification = Notification::query()->where('member_id', $member->id)->whereKey($id)->first();
        if (! $notification instanceof Notification || $this->visible($member, new Collection([$notification]))->isEmpty()) {
            throw new NotFoundHttpException;
        }
        $notification->read_at ??= now()->toImmutable();
        $notification->save();
    }

    public function readAll(User $member): int
    {
        $ids = $this->visible($member, Notification::query()->where('member_id', $member->id)->whereNull('read_at')->get())->modelKeys();

        return $ids === [] ? 0 : Notification::query()->whereIn('id', $ids)->update(['read_at' => now()]);
    }

    public function notify(User $member, string $source, string $module, ?Model $subject, string $key, array $params, string $dedupe): void
    {
        try {
            $this->persistNotification($member, $source, $module, $subject, $key, $params, $dedupe);
        } catch (\Throwable $exception) {
            report($exception);
        }
    }

    private function persistNotification(User $member, string $source, string $module, ?Model $subject, string $key, array $params, string $dedupe): void
    {
        if (! in_array($source, self::SOURCES, true) || $subject === null) {
            return;
        }
        $channel = $this->preferences($member)[$source];
        if ($channel === 'off' || ! $this->canView($member, $module, $subject)) {
            return;
        }
        // The row also records that an email-only notification was already sent; the inbox hides it again in visible().
        $notification = Notification::query()->firstOrCreate(['member_id' => $member->id, 'dedupe_key' => $dedupe], [
            'source' => $source, 'module' => $module, 'subject_type' => $subject->getMorphClass(), 'subject_id' => $subject->getKey(),
            'title_key' => $key, 'title_params' => $params, 'in_app' => in_array($channel, ['in_app', 'both'], true),
        ]);
        if ($notification->wasRecentlyCreated && in_array($channel, ['email', 'both'], true) && in_array($source, self::EMAIL_SOURCES, true) && filled($member->email)) {
            Mail::to($member->email)->send(new NotificationMail($key));
            $notification->forceFill(['emailed_at' => now()])->save();
        }
    }

    public function notifyAutomation(User $member, string $module, Model $subject, string $title, string $dedupe): void
    {
        $this->access->authorize($member, $module, ModuleCapability::View, $subject);
        Notification::query()->firstOrCreate(['member_id' => $member->id, 'dedupe_key' => $dedupe], [
            'source' => 'automation',
            'module' => $module,
            'subject_type' => $subject->getMorphClass(),
            'subject_id' => $subject->getKey(),
            'title_key' => 'Automation notification',
            'title_params' => ['title' => $title],
            'in_app' => true,
        ]);
    }

    public function prune(): int
    {
        $readCutoff = now()->subDays(30);
        $unreadCutoff = now()->subDays(90);

        return Notification::query()
            ->where(fn ($query) => $query->where(fn ($old) => $old->whereNotNull('read_at')->where('created_at', '<', $readCutoff))
                ->orWhere('created_at', '<', $unreadCutoff))
            ->whereNotExists(HouseholdReminder::query()->selectRaw('1')
                ->where('notifications.source', 'reminder')
                ->whereColumn('household_reminders.recipient_user_id', 'notifications.member_id')
                ->whereRaw("notifications.dedupe_key = 'reminder:' || household_reminders.id")
                ->where(fn ($query) => $query
                    ->where('snoozed_until', '>=', $readCutoff)
                    ->orWhere(fn ($unread) => $unread->whereNull('notifications.read_at')->where('snoozed_until', '>=', $unreadCutoff)))
                ->toBase())
            ->delete();
    }

    /**
     * The rows the member may still see, in their original order, in a fixed number of queries:
     * subjects, their permissions and snoozed reminders are loaded per type and module, not per row.
     *
     * @param  Collection<int, Notification>  $notifications
     * @return Collection<int, Notification>
     */
    private function visible(User $member, Collection $notifications): Collection
    {
        $preferences = $this->preferences($member);
        $rows = $notifications->filter(fn (Notification $row): bool => $row->in_app
            && in_array($preferences[$row->source] ?? 'in_app', ['in_app', 'both'], true));

        $reminderIds = $rows->mapWithKeys(fn (Notification $row): array => $row->source === 'reminder'
            && preg_match('/^reminder:(\d+)$/D', $row->dedupe_key, $matches) ? [$row->id => (int) $matches[1]] : []);
        $snoozed = $reminderIds->isEmpty() ? [] : HouseholdReminder::query()->whereKey($reminderIds->values()->all())
            ->where('recipient_user_id', $member->id)->where('snoozed_until', '>', now())->pluck('id', 'id')->all();
        $rows = $rows->reject(fn (Notification $row): bool => isset($snoozed[$reminderIds->get($row->id)]));

        $subjects = [];
        foreach ($rows->whereNotNull('subject_type')->whereNotNull('subject_id')->groupBy('subject_type') as $type => $group) {
            $subjects[$type] = $group->firstOrFail()->subject_type::query()->findMany($group->pluck('subject_id')->unique()->values()->all())->keyBy->getKey();
        }
        $subjectOf = fn (Notification $row): ?Model => ($subjects[$row->subject_type] ?? null)?->get($row->subject_id);

        $permissions = [];
        foreach ($rows->groupBy('module') as $module => $group) {
            if ($module !== 'core') {
                $permissions[$module] = $this->access->resourcePermissions($member, $module, [ModuleCapability::View], $group->map($subjectOf)->filter());
            }
        }

        return $rows->filter(function (Notification $row) use ($subjectOf, $permissions): bool {
            $subject = $subjectOf($row);

            return $subject !== null && ($row->module === 'core' || $permissions[$row->module]($subject, ModuleCapability::View));
        })->values();
    }

    private function canView(User $member, string $module, Model $subject): bool
    {
        if ($module === 'core') {
            return true;
        }
        try {
            $this->access->authorize($member, $module, ModuleCapability::View, $subject);

            return true;
        } catch (AuthorizationException|ModuleDisabled|ModuleNotFound) {
            return false;
        }
    }
}
