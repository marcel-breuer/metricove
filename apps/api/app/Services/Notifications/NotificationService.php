<?php

namespace App\Services\Notifications;

use App\Enums\ModuleCapability;
use App\Exceptions\ModuleDisabled;
use App\Exceptions\ModuleNotFound;
use App\Models\Notification;
use App\Models\User;
use App\Services\Modules\ModuleAccessService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Pagination\LengthAwarePaginator;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

class NotificationService
{
    private const SOURCES = ['reminder', 'task_due', 'task_assigned', 'mcp_approval'];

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
                throw \Illuminate\Validation\ValidationException::withMessages(['preferences' => 'Notification preferences contain an unsupported source or channel.']);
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

        $visible = $query->get()->filter(fn (Notification $notification): bool => $this->visible($member, $notification))->values();
        $page = max(1, LengthAwarePaginator::resolveCurrentPage());

        return new LengthAwarePaginator($visible->forPage($page, 30)->values(), $visible->count(), 30, $page, ['path' => LengthAwarePaginator::resolveCurrentPath()]);
    }

    public function unreadCount(User $member): int
    {
        return Notification::query()->where('member_id', $member->id)->whereNull('read_at')->get()
            ->filter(fn (Notification $notification): bool => $this->visible($member, $notification))->count();
    }

    public function read(User $member, int $id): void
    {
        $notification = Notification::query()->where('member_id', $member->id)->whereKey($id)->first();
        if (! $notification instanceof Notification || ! $this->visible($member, $notification)) {
            throw new NotFoundHttpException;
        }
        $notification->read_at ??= now();
        $notification->save();
    }

    public function readAll(User $member): int
    {
        $ids = Notification::query()->where('member_id', $member->id)->whereNull('read_at')->get()
            ->filter(fn (Notification $notification): bool => $this->visible($member, $notification))->modelKeys();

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
        if (! in_array($source, self::SOURCES, true) || ! in_array(($this->preferences($member)[$source] ?? 'in_app'), ['in_app', 'both'], true) || $subject === null || ! $this->canView($member, $module, $subject)) {
            return;
        }
        Notification::query()->firstOrCreate(['member_id' => $member->id, 'dedupe_key' => $dedupe], [
            'source' => $source, 'module' => $module, 'subject_type' => $subject->getMorphClass(), 'subject_id' => $subject->getKey(),
            'title_key' => $key, 'title_params' => $params,
        ]);
    }

    public function prune(): int
    {
        return Notification::query()->where(fn ($query) => $query->where(fn ($old) => $old->whereNotNull('read_at')->where('created_at', '<', now()->subDays(30)))->orWhere('created_at', '<', now()->subDays(90)))->delete();
    }

    private function visible(User $member, Notification $notification): bool
    {
        if (! in_array(($this->preferences($member)[$notification->source] ?? 'in_app'), ['in_app', 'both'], true)) {
            return false;
        }
        $subject = $notification->subject_type && $notification->subject_id ? $notification->subject_type::query()->find($notification->subject_id) : null;

        return $subject instanceof Model && $this->canView($member, $notification->module, $subject);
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
