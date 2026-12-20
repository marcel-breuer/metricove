<?php

namespace App\Services\Automations;

use App\Models\HouseholdAuditEvent;
use App\Models\HouseholdAutomation;
use App\Models\HouseholdAutomationRun;
use App\Models\HouseholdSettings;
use App\Models\HouseholdTask;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

class AutomationRules
{
    public function __construct(private readonly AutomationCatalogue $catalogue) {}

    /** @return array<string, mixed> */
    public function index(User $actor): array
    {
        Gate::forUser($actor)->authorize('viewAny', HouseholdAutomation::class);
        $page = HouseholdAutomation::query()
            ->where(fn ($query) => $query->where('owner_user_id', $actor->id)->orWhere('is_private', false))
            ->with('lastRun')->orderByDesc('id')->paginate(30);

        return [
            'rules' => $page->getCollection()->map(fn (HouseholdAutomation $rule) => $this->present($actor, $rule))->all(),
            'meta' => ['current_page' => $page->currentPage(), 'last_page' => $page->lastPage()],
        ];
    }

    /** @param array<string, mixed> $data
     * @return array<string, mixed>
     */
    public function save(User $actor, array $data, ?int $id = null): array
    {
        return DB::transaction(function () use ($actor, $data, $id): array {
            HouseholdSettings::query()->whereKey(1)->lockForUpdate()->firstOrFail();
            $actor = User::query()->whereKey($actor->id)->lockForUpdate()->firstOrFail();
            if ($id === null) {
                Gate::forUser($actor)->authorize('create', HouseholdAutomation::class);
                if (HouseholdAutomation::query()->where('owner_user_id', $actor->id)->count() >= 50) {
                    throw ValidationException::withMessages(['name' => 'A member can have up to 50 automations.']);
                }
                $rule = new HouseholdAutomation(['owner_user_id' => $actor->id, 'enabled' => false]);
            } else {
                $rule = $this->ownedRule($actor, $id, lock: true);
            }
            $rule->fill([
                'name' => $data['name'],
                'is_private' => $data['visibility'] === 'private',
                'trigger' => $data['trigger'],
                'subject_id' => (int) $data['subject_id'],
                'trigger_threshold' => $data['trigger_threshold'] ?? null,
                'action' => $data['action'],
                'shopping_list_id' => $data['shopping_list_id'] ?? null,
                'action_text' => $data['action_text'] ?? null,
            ]);
            $subject = $this->catalogue->subject($actor, $rule);
            $this->catalogue->checkAudience($subject, $this->catalogue->destination($actor, $rule), $actor);
            if ($rule->isDirty(['trigger', 'subject_id', 'trigger_threshold'])) {
                $rule->trigger_marker = $subject instanceof HouseholdTask ? $this->catalogue->taskMarker($subject) : null;
            }
            $rule->save();
            $this->audit($actor, $rule, $id === null ? 'created' : 'updated');

            return $this->present($actor, $rule->load('lastRun'));
        }, 5);
    }

    /** @return array<string, mixed> */
    public function toggle(User $actor, int $id, bool $enabled): array
    {
        return DB::transaction(function () use ($actor, $id, $enabled): array {
            HouseholdSettings::query()->whereKey(1)->lockForUpdate()->firstOrFail();
            $actor = User::query()->whereKey($actor->id)->lockForUpdate()->firstOrFail();
            $rule = $this->ownedRule($actor, $id, lock: true);
            if ($rule->enabled !== $enabled) {
                // Capture a new completion baseline when enabling. Paused events are not replayed.
                if ($enabled) {
                    $subject = $this->catalogue->subject($actor, $rule);
                    $this->catalogue->checkAudience($subject, $this->catalogue->destination($actor, $rule), $actor);
                    if ($subject instanceof HouseholdTask) {
                        $rule->trigger_marker = $this->catalogue->taskMarker($subject);
                    }
                }
                $rule->enabled = $enabled;
                $rule->save();
                $this->audit($actor, $rule, $enabled ? 'enabled' : 'disabled');
            }

            return $this->present($actor, $rule->load('lastRun'));
        }, 5);
    }

    /** @return list<array<string, mixed>> */
    public function history(User $actor, int $id): array
    {
        return $this->ownedRule($actor, $id)->runs()->latest('id')->limit(50)->get()->map($this->presentRun(...))->all();
    }

    public function delete(User $actor, int $id): void
    {
        DB::transaction(function () use ($actor, $id): void {
            $rule = $this->ownedRule($actor, $id, lock: true);
            $this->audit($actor, $rule, 'deleted');
            $rule->delete();
        }, 5);
    }

    private function ownedRule(User $actor, int $id, bool $lock = false): HouseholdAutomation
    {
        $query = HouseholdAutomation::query();
        if ($lock) {
            $query->lockForUpdate();
        }
        $rule = $query->findOrFail($id);
        Gate::forUser($actor)->authorize('update', $rule);

        return $rule;
    }

    private function audit(User $actor, HouseholdAutomation $rule, string $action): void
    {
        HouseholdAuditEvent::query()->create([
            'actor_user_id' => $actor->id,
            'subject_user_id' => $actor->id,
            'action' => 'automation.'.$action,
            'details' => ['rule_id' => $rule->id],
            'created_at' => now(),
        ]);
    }

    /** @return array<string, mixed> */
    private function present(User $actor, HouseholdAutomation $rule): array
    {
        $owned = $rule->owner_user_id === $actor->id;
        $summary = [
            'id' => $rule->id, 'name' => $rule->name, 'owner_user_id' => $rule->owner_user_id,
            'visibility' => $rule->is_private ? 'private' : 'household',
            'enabled' => $rule->enabled, 'trigger' => $rule->trigger->value, 'action' => $rule->action->value,
            'can_manage' => $owned,
        ];

        return $owned ? $summary + [
            'subject_id' => $rule->subject_id,
            'trigger_threshold' => $rule->trigger_threshold,
            'shopping_list_id' => $rule->shopping_list_id,
            'action_text' => $rule->action_text,
            'last_run' => $rule->lastRun === null ? null : $this->presentRun($rule->lastRun),
        ] : $summary;
    }

    /** @return array<string, mixed> */
    private function presentRun(HouseholdAutomationRun $run): array
    {
        return ['id' => $run->id, 'result' => $run->result, 'error' => $run->error, 'ran_at' => $run->ran_at->toIso8601String()];
    }
}
