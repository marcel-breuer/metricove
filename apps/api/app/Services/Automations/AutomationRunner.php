<?php

namespace App\Services\Automations;

use App\Exceptions\ModuleDisabled;
use App\Exceptions\ModuleNotFound;
use App\Models\HouseholdAutomation;
use App\Models\HouseholdSettings;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\DeadlockException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Throwable;

class AutomationRunner
{
    public function __construct(private readonly AutomationCatalogue $catalogue) {}

    public function scan(): void
    {
        HouseholdAutomation::query()->where('enabled', true)->select('id')->eachById(function (HouseholdAutomation $rule): void {
            $this->run($rule->id);
        });
    }

    private function run(int $id): void
    {
        DB::transaction(function () use ($id): void {
            // Synchronize live access with module changes and private-resource grants.
            HouseholdSettings::query()->whereKey(1)->lockForUpdate()->firstOrFail();
            $rule = HouseholdAutomation::query()->lockForUpdate()->find($id);
            if ($rule === null || ! $rule->enabled) {
                return;
            }

            $lastRun = $rule->lastRun()->first();
            $limited = $lastRun !== null && $lastRun->ran_at->greaterThan(now()->subHour());

            try {
                // A savepoint rolls back the action and its successful audit row together.
                DB::transaction(function () use ($rule, $limited): void {
                    $owner = User::query()->whereKey($rule->owner_user_id)->where('is_active', true)->first();
                    if ($owner === null) {
                        throw new AuthorizationException('The automation owner is inactive.');
                    }
                    $subject = $this->catalogue->subject($owner, $rule);
                    $destination = $this->catalogue->destination($owner, $rule);
                    $this->catalogue->checkAudience($subject, $destination, $owner);
                    $marker = $this->catalogue->marker($owner, $rule, $subject, $destination !== null && ! $destination->isPrivate());
                    if ($marker === null) {
                        if ($rule->trigger_marker !== null) {
                            $rule->update(['trigger_marker' => null]);
                        }

                        return;
                    }
                    if ($limited || $marker === $rule->trigger_marker) {
                        return;
                    }

                    $run = $rule->runs()->create(['result' => 'succeeded', 'ran_at' => now()]);
                    $this->catalogue->execute($owner, $rule, $subject, $run->id);
                    $rule->update(['trigger_marker' => $marker]);
                    $this->pruneRuns($rule, $run->id);
                });
            } catch (ModuleDisabled|ModuleNotFound|AuthorizationException|NotFoundHttpException) {
                $this->recordFailure($rule, $limited, 'skipped', 'access_unavailable');
            } catch (ValidationException) {
                $this->recordFailure($rule, $limited, 'failed', 'action_rejected');
            } catch (DeadlockException $exception) {
                throw $exception;
            } catch (Throwable $exception) {
                // Exception messages may contain private content or SQL bindings.
                report(new \RuntimeException('Household automation execution failed ('.$exception::class.').'));
                $this->recordFailure($rule, $limited, 'failed', 'execution_failed');
            }
        }, 5);
    }

    private function recordFailure(HouseholdAutomation $rule, bool $limited, string $result, string $error): void
    {
        if (! $limited) {
            $run = $rule->runs()->create(['result' => $result, 'error' => $error, 'ran_at' => now()]);
            $this->pruneRuns($rule, $run->id);
        }
    }

    private function pruneRuns(HouseholdAutomation $rule, int $latestId): void
    {
        $oldestKept = $rule->runs()->where('id', '<=', $latestId)->orderByDesc('id')->offset(49)->limit(1)->value('id');
        if ($oldestKept !== null) {
            $rule->runs()->where('id', '<', $oldestKept)->delete();
        }
    }
}
