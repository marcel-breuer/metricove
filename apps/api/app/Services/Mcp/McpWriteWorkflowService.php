<?php

namespace App\Services\Mcp;

use App\Exceptions\ModuleDisabled;
use App\Models\HouseholdAuditEvent;
use App\Models\HouseholdSettings;
use App\Models\McpAccessToken;
use App\Models\McpActionPreview;
use App\Models\User;
use App\Services\Notifications\NotificationService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpException;

class McpWriteWorkflowService
{
    public const BATCH = 'batch';

    public const BATCH_LIMIT = 10;

    public function __construct(
        private readonly McpAccessService $access,
        private readonly McpWriteWorkflowRegistry $registry,
        private readonly McpModulePermissionService $modulePermissions,
    ) {}

    /** @param array<string, mixed> $arguments
     * @return array<string, mixed>
     */
    public function preview(McpAccessToken $token, string $workflowName, array $arguments): array
    {
        $validated = $this->registry->validate($workflowName, $arguments);
        $definition = $this->registry->get($workflowName);
        $actor = $this->access->assertTokenAllows($token, $definition['module'] === 'reminders' ? 'core:reminders:edit' : $definition['module'].':'.$definition['capability']);
        $this->registry->assertRecipeUnitNotesFit($actor, $workflowName, $validated);
        $summary = isset($definition['preview']) ? ($definition['preview'])($actor, $validated) : null;

        return DB::transaction(function () use ($token, $workflowName, $validated, $definition, $summary): array {
            HouseholdSettings::query()->whereKey(1)->lockForUpdate()->firstOrFail();
            $freshToken = McpAccessToken::query()->whereKey($token->id)->lockForUpdate()->firstOrFail();
            $actor = $this->authorizeWorkflowToken($freshToken, $workflowName, $definition, $validated);
            $this->registry->authorizeResources($workflowName, $actor, $validated);

            $actionType = $this->modulePermissions->actionType($workflowName);
            if (! $this->modulePermissions->requiresApproval($actor, $freshToken, $definition['module'], $actionType)) {
                $this->registry->assertRecipeUnitNotesFit($actor, $workflowName, $validated);
                $result = $this->registry->execute($workflowName, $actor, $validated);
                HouseholdAuditEvent::query()->create([
                    'actor_user_id' => $actor->id,
                    'subject_user_id' => $actor->id,
                    'action' => 'mcp.action.executed_without_approval',
                    'details' => ['token_id' => $freshToken->id, 'module' => $definition['module'], 'action' => $workflowName, 'action_type' => $actionType, 'payload_fields' => array_keys($validated)],
                ]);

                return ['state' => 'executed', 'action' => $definition['title'], 'result' => $result];
            }

            $preview = McpActionPreview::query()->create([
                'id' => (string) Str::uuid(),
                'user_id' => $actor->id,
                'mcp_access_token_id' => $freshToken->id,
                'action' => 'workflow:'.$workflowName,
                'payload' => ['arguments' => $validated, ...($summary === null ? [] : ['preview' => $summary])],
                'state' => 'pending',
                'expires_at' => now()->addMinutes(10),
            ]);
            app(NotificationService::class)->notify(
                $actor, 'mcp_approval', 'core', $preview, 'MCP approval pending', [], 'mcp_approval:'.$preview->id,
            );
            $this->audit($actor, 'mcp.action.previewed', $preview, $freshToken, ['module' => $definition['module']]);

            return [
                'preview_id' => $preview->id,
                'state' => 'pending_human_approval',
                'action' => $definition['title'],
                'details' => $validated,
                ...($summary === null ? [] : ['summary' => $summary]),
                'expires_at' => $preview->expires_at->toISOString(),
            ];
        }, 3);
    }

    /** @return list<array<string, mixed>> */
    public function pendingFor(User $user): array
    {
        return McpActionPreview::query()
            ->where('user_id', $user->id)
            ->where('action', 'like', 'workflow:%')
            ->whereIn('state', ['pending', 'approved'])
            ->where('expires_at', '>', now())
            ->orderBy('created_at')
            ->get()
            ->map(function (McpActionPreview $preview): array {
                $payload = $preview->payload;
                $batch = $this->workflowName($preview) === self::BATCH;
                if ($batch) {
                    $operations = $payload['operations'] ?? [];
                    $details = [];
                    foreach ($operations as $index => $operation) {
                        $details[($index + 1).'. '.$this->registry->get($operation['workflow'])['title']] = json_encode($operation['arguments'], JSON_THROW_ON_ERROR);
                    }
                    $title = 'Batch of '.count($operations).' changes';
                    $summary = null;
                } else {
                    $title = $this->registry->get($this->workflowName($preview))['title'];
                    $details = $payload['arguments'] ?? [];
                    $summary = $payload['preview'] ?? null;
                }

                return [
                    'id' => $preview->id,
                    'action' => $title,
                    'state' => $preview->state,
                    'details' => $details,
                    'summary' => $summary,
                    'token_name' => $preview->token()->value('name') ?? 'Revoked token',
                    'expires_at' => $preview->expires_at->toISOString(),
                ];
            })
            ->all();
    }

    public function approve(User $user, string $previewId): void
    {
        $unavailable = false;
        DB::transaction(function () use ($user, $previewId, &$unavailable): void {
            HouseholdSettings::query()->whereKey(1)->lockForUpdate()->firstOrFail();
            $preview = McpActionPreview::query()->where('user_id', $user->id)->whereKey($previewId)->lockForUpdate()->firstOrFail();
            $workflowName = $this->workflowName($preview);
            if ($workflowName === null || ! in_array($preview->state, ['pending', 'approved'], true)) {
                $unavailable = true;

                return;
            }

            $token = McpAccessToken::query()->whereKey($preview->mcp_access_token_id)->lockForUpdate()->firstOrFail();
            [$actor, $operations] = $this->authorizeOperations($token, $preview);

            if ($preview->expires_at->isPast()) {
                $preview->forceFill(['state' => 'expired'])->save();
                $unavailable = true;

                return;
            }
            if ($preview->state === 'approved') {
                return;
            }

            foreach ($operations as $operation) {
                $this->registry->assertRecipeUnitNotesFit($actor, $operation['name'], $operation['arguments']);
            }
            $preview->forceFill(['state' => 'approved', 'approved_at' => now()])->save();
            $this->audit($actor, 'mcp.action.approved', $preview, $token, ['module' => $this->modules($operations), 'approved_by' => $user->id]);

            if ($token->complete_on_approval) {
                try {
                    // A nested transaction is a savepoint, so a failed execution never discards the approval.
                    DB::transaction(fn (): array => $this->executeApproved($preview, $actor, $token, $operations, (string) Str::uuid(), ['approved_by' => $user->id, 'completed_on_approval' => true]));
                } catch (ValidationException|AuthorizationException|ModuleDisabled|HttpException) {
                    $this->audit($actor, 'mcp.action.completion_failed', $preview, $token, ['module' => $this->modules($operations), 'approved_by' => $user->id]);
                }
            }
        }, 3);

        if ($unavailable) {
            throw new AuthorizationException('This action is no longer awaiting approval.');
        }
    }

    public function reject(User $user, string $previewId): void
    {
        DB::transaction(function () use ($user, $previewId): void {
            HouseholdSettings::query()->whereKey(1)->lockForUpdate()->firstOrFail();
            $preview = McpActionPreview::query()->where('user_id', $user->id)->whereKey($previewId)->lockForUpdate()->firstOrFail();
            if ($this->workflowName($preview) === null || ! in_array($preview->state, ['pending', 'approved'], true)) {
                throw new AuthorizationException('This action is no longer awaiting approval.');
            }

            $preview->forceFill(['state' => 'rejected'])->save();
            HouseholdAuditEvent::query()->create([
                'actor_user_id' => $user->id,
                'subject_user_id' => $user->id,
                'action' => 'mcp.action.rejected',
                'details' => ['preview_id' => $preview->id, 'action' => $preview->action],
            ]);
        }, 3);
    }

    /** @return array<string, mixed> */
    public function complete(McpAccessToken $token, string $previewId, string $idempotencyKey): array
    {
        if (! Str::isUuid($previewId) || ! Str::isUuid($idempotencyKey)) {
            throw ValidationException::withMessages(['arguments' => 'The approved action identifier is invalid.']);
        }

        try {
            $result = DB::transaction(function () use ($token, $previewId, $idempotencyKey): ?array {
                HouseholdSettings::query()->whereKey(1)->lockForUpdate()->firstOrFail();
                $freshToken = McpAccessToken::query()->whereKey($token->id)->lockForUpdate()->firstOrFail();
                $preview = McpActionPreview::query()->whereKey($previewId)
                    ->where('mcp_access_token_id', $freshToken->id)->lockForUpdate()->firstOrFail();
                $workflowName = $this->workflowName($preview);
                if ($workflowName === null) {
                    throw new AuthorizationException('The MCP action is unavailable.');
                }

                [$actor, $operations] = $this->authorizeOperations($freshToken, $preview);
                if ($preview->user_id !== $actor->id) {
                    throw new AuthorizationException('The MCP action is unavailable.');
                }
                if ($preview->state === 'completed') {
                    if ($preview->idempotency_key !== $idempotencyKey || ! is_array($preview->result)) {
                        throw new AuthorizationException('The MCP action is unavailable.');
                    }

                    return $preview->result;
                }
                if ($preview->state !== 'approved' || $preview->expires_at->isPast()) {
                    if ($preview->state === 'approved') {
                        $preview->forceFill(['state' => 'expired'])->save();
                    }

                    return null;
                }

                $result = $this->executeApproved($preview, $actor, $freshToken, $operations, $idempotencyKey);

                return $result;
            }, 3);

            if (! is_array($result)) {
                throw new AuthorizationException('The approved action has expired.');
            }

            return $result;
        } catch (UniqueConstraintViolationException $exception) {
            throw new AuthorizationException('The MCP action idempotency key has already been used.', 0, $exception);
        }
    }

    /** @return array{preview_id: string, state: string, expires_at: string, result?: array<string, mixed>} */
    public function status(McpAccessToken $token, string $previewId): array
    {
        if (! Str::isUuid($previewId)) {
            throw ValidationException::withMessages(['arguments' => 'The approved action identifier is invalid.']);
        }

        $preview = McpActionPreview::query()->whereKey($previewId)
            ->where('mcp_access_token_id', $token->id)->where('action', 'like', 'workflow:%')->firstOrFail();
        $state = in_array($preview->state, ['pending', 'approved'], true) && $preview->expires_at->isPast() ? 'expired' : $preview->state;

        return [
            'preview_id' => $preview->id,
            'state' => $state,
            'expires_at' => $preview->expires_at->toISOString(),
            ...($state === 'completed' && is_array($preview->result) ? ['result' => $preview->result] : []),
        ];
    }

    /**
     * @param  list<array{name: string, definition: array<string, mixed>, arguments: array<string, mixed>}>  $operations
     * @param  array<string, mixed>  $auditExtra
     * @return array<string, mixed>
     */
    private function executeApproved(McpActionPreview $preview, User $actor, McpAccessToken $token, array $operations, string $idempotencyKey, array $auditExtra = []): array
    {
        // Every operation of a batch runs inside the caller's transaction, so one failure undoes all of them.
        foreach ($operations as $operation) {
            $this->registry->assertRecipeUnitNotesFit($actor, $operation['name'], $operation['arguments']);
            $this->registry->execute($operation['name'], $actor, $operation['arguments']);
        }
        $result = ['status' => 'completed'];
        $preview->forceFill([
            'state' => 'completed',
            'idempotency_key' => $idempotencyKey,
            'result' => $result,
            'completed_at' => now(),
        ])->save();
        $this->audit($actor, 'mcp.action.executed', $preview, $token, ['module' => $this->modules($operations), ...$auditExtra]);

        return $result;
    }

    /**
     * Revalidates every stored operation and checks the token and resource access of each one.
     *
     * @return array{0: User, 1: list<array{name: string, definition: array<string, mixed>, arguments: array<string, mixed>}>}
     */
    private function authorizeOperations(McpAccessToken $token, McpActionPreview $preview): array
    {
        $stored = $this->workflowName($preview) === self::BATCH
            ? array_map(fn (array $operation): array => ['name' => $operation['workflow'], 'arguments' => $operation['arguments']], $preview->payload['operations'] ?? [])
            : [['name' => (string) $this->workflowName($preview), 'arguments' => $preview->payload['arguments'] ?? []]];
        if ($stored === []) {
            throw new AuthorizationException('The MCP action is unavailable.');
        }

        $actor = null;
        $operations = [];
        foreach ($stored as $operation) {
            $definition = $this->registry->get($operation['name']);
            // Execution rechecks time-sensitive values. A completed action can still be replayed after its deadline.
            $arguments = $this->registry->validate($operation['name'], $operation['arguments'], isStored: true);
            $actor = $this->authorizeWorkflowToken($token, $operation['name'], $definition, $arguments);
            $this->registry->authorizeResources($operation['name'], $actor, $arguments);
            $operations[] = ['name' => $operation['name'], 'definition' => $definition, 'arguments' => $arguments];
        }

        return [$actor, $operations];
    }

    /** @param list<array{definition: array<string, mixed>}> $operations */
    private function modules(array $operations): string
    {
        return implode(',', array_unique(array_map(fn (array $operation): string => $operation['definition']['module'], $operations)));
    }

    /**
     * Several typed write operations approved and completed as one unit.
     *
     * @param  array<mixed>  $operations
     * @return array<string, mixed>
     */
    public function previewBatch(McpAccessToken $token, array $operations): array
    {
        if (! array_is_list($operations) || $operations === [] || count($operations) > self::BATCH_LIMIT) {
            throw ValidationException::withMessages(['operations' => 'A batch needs between 1 and '.self::BATCH_LIMIT.' operations.']);
        }

        $prepared = [];
        foreach ($operations as $operation) {
            $tool = is_array($operation) ? ($operation['workflow'] ?? null) : null;
            if (! is_array($operation) || array_diff(array_keys($operation), ['workflow', 'arguments']) !== []
                || ! is_string($tool) || ! str_starts_with($tool, 'preview_') || ! is_array($operation['arguments'] ?? null)) {
                throw ValidationException::withMessages(['operations' => 'Each operation needs a preview workflow name and arguments.']);
            }
            $name = substr($tool, strlen('preview_'));
            try {
                $definition = $this->registry->get($name);
            } catch (\InvalidArgumentException) {
                throw ValidationException::withMessages(['operations' => 'Unknown batch operation.']);
            }
            $prepared[] = ['name' => $name, 'definition' => $definition, 'arguments' => $this->registry->validate($name, $operation['arguments'])];
        }

        return DB::transaction(function () use ($token, $prepared): array {
            HouseholdSettings::query()->whereKey(1)->lockForUpdate()->firstOrFail();
            $freshToken = McpAccessToken::query()->whereKey($token->id)->lockForUpdate()->firstOrFail();
            $actor = null;
            $needsApproval = false;
            $stored = [];
            $details = [];
            foreach ($prepared as $index => $operation) {
                $actor = $this->authorizeWorkflowToken($freshToken, $operation['name'], $operation['definition'], $operation['arguments']);
                $this->registry->authorizeResources($operation['name'], $actor, $operation['arguments']);
                $this->registry->assertRecipeUnitNotesFit($actor, $operation['name'], $operation['arguments']);
                $needsApproval = $this->modulePermissions->requiresApproval($actor, $freshToken, $operation['definition']['module'], $this->modulePermissions->actionType($operation['name'])) || $needsApproval;
                $stored[] = ['workflow' => $operation['name'], 'arguments' => $operation['arguments']];
                $details[] = ['action' => $operation['definition']['title'], 'details' => $operation['arguments']];
            }

            if (! $needsApproval) {
                $results = array_map(fn (array $operation): mixed => $this->registry->execute($operation['name'], $actor, $operation['arguments']), $prepared);
                HouseholdAuditEvent::query()->create([
                    'actor_user_id' => $actor->id,
                    'subject_user_id' => $actor->id,
                    'action' => 'mcp.action.executed_without_approval',
                    'details' => ['token_id' => $freshToken->id, 'module' => $this->modules($prepared), 'action' => self::BATCH, 'operations' => array_column($prepared, 'name')],
                ]);

                return ['state' => 'executed', 'action' => 'Batch of '.count($prepared).' changes', 'results' => $results];
            }

            $preview = McpActionPreview::query()->create([
                'id' => (string) Str::uuid(),
                'user_id' => $actor->id,
                'mcp_access_token_id' => $freshToken->id,
                'action' => 'workflow:'.self::BATCH,
                'payload' => ['operations' => $stored],
                'state' => 'pending',
                'expires_at' => now()->addMinutes(10),
            ]);
            app(NotificationService::class)->notify(
                $actor, 'mcp_approval', 'core', $preview, 'MCP approval pending', [], 'mcp_approval:'.$preview->id,
            );
            $this->audit($actor, 'mcp.action.previewed', $preview, $freshToken, ['module' => $this->modules($prepared), 'operations' => count($prepared)]);

            return [
                'preview_id' => $preview->id,
                'state' => 'pending_human_approval',
                'action' => 'Batch of '.count($prepared).' changes',
                'operations' => $details,
                'expires_at' => $preview->expires_at->toISOString(),
            ];
        }, 3);
    }

    private function workflowName(McpActionPreview $preview): ?string
    {
        if (! str_starts_with($preview->action, 'workflow:')) {
            return null;
        }

        return substr($preview->action, strlen('workflow:'));
    }

    /** @param array{module: string, title: string, capabilities: list<string>, required_scopes?: list<string>} $definition */
    private function authorizeWorkflowToken(McpAccessToken $token, string $workflowName, array $definition, array $arguments): User
    {
        $token->refresh();
        $owner = User::query()->whereKey($token->user_id)->where('is_active', true)->first();
        if ($owner instanceof User) {
            $this->modulePermissions->authorizeScope($owner, $definition['module'] === 'reminders' ? 'core:reminders:edit' : $definition['module'].':write', $token);
        }

        $actor = null;
        foreach ($this->registry->requiredCapabilities($workflowName, $arguments) as $capability) {
            try {
                $scope = $definition['module'] === 'reminders' ? 'core:reminders:edit' : $definition['module'].':'.$capability;
                $actor = $this->access->assertTokenAllows($token, $scope);
                break;
            } catch (AuthorizationException|ModuleDisabled) {
                // The domain service still checks the exact operation and resource capability.
            }
        }

        if (isset($definition['required_scopes'])) {
            foreach ($definition['required_scopes'] as $scope) {
                $this->access->assertTokenAllows($token, $scope);
            }
        }

        if (! $actor instanceof User) {
            throw new AuthorizationException('The MCP action is unavailable.');
        }

        foreach ($this->registry->additionalTokenScopes($workflowName, $arguments) as $scope) {
            $this->access->assertTokenAllows($token, $scope);
        }

        return $actor;
    }

    /** @param array<string, mixed> $extra */
    private function audit(User $actor, string $action, McpActionPreview $preview, McpAccessToken $token, array $extra = []): void
    {
        HouseholdAuditEvent::query()->create([
            'actor_user_id' => $actor->id,
            'subject_user_id' => $actor->id,
            'action' => $action,
            'details' => array_merge(['preview_id' => $preview->id, 'token_id' => $token->id, 'action' => $preview->action], $extra),
        ]);
    }
}
