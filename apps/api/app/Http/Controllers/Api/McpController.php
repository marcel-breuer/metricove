<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\McpAccessToken;
use App\Models\User;
use App\Services\AI\AssistantToolRegistry;
use App\Services\Mcp\AssistantReadToolHandler;
use App\Services\Mcp\McpAccessService;
use App\Services\Mcp\McpActivityRecorder;
use App\Services\Mcp\McpApiReference;
use App\Services\Mcp\McpCompactToolHandler;
use App\Services\Mcp\McpDomainReadToolHandler;
use App\Services\Mcp\McpDomainReadWorkflowRegistry;
use App\Services\Mcp\McpHouseholdOverview;
use App\Services\Mcp\McpWriteBatchToolHandler;
use App\Services\Mcp\McpWriteCompleteToolHandler;
use App\Services\Mcp\McpWriteStatusToolHandler;
use App\Services\Mcp\McpWriteToolHandler;
use App\Services\Mcp\McpWriteWorkflowRegistry;
use App\Services\Mcp\McpWriteWorkflowService;
use App\Services\Mcp\UtilityReadingCompleteToolHandler;
use App\Services\Mcp\UtilityReadingMcpService;
use App\Services\Mcp\UtilityReadingPreviewToolHandler;
use App\Services\Search\HouseholdSearchService;
use Illuminate\Http\Request;
use Mcp\Schema\Tool as McpToolSchema;
use Mcp\Schema\ToolAnnotations;
use Mcp\Server\Authorization\AccessToken;
use Mcp\Server\Server;
use Mcp\Server\Transport\Http\Middleware\CorsMiddleware;
use Mcp\Server\Transport\Http\Middleware\DnsRebindingProtectionMiddleware;
use Mcp\Server\Transport\StatelessHttpTransport;
use Mcp\Server\Transport\StreamableHttpTransport;
use Nyholm\Psr7\Factory\Psr17Factory;
use Psr\Http\Message\ResponseInterface;
use Symfony\Bridge\PsrHttpMessage\Factory\HttpFoundationFactory;
use Symfony\Bridge\PsrHttpMessage\Factory\PsrHttpFactory;
use Symfony\Component\HttpFoundation\Response;

class McpController extends Controller
{
    public const APPROVAL_GUIDE_URI = 'metricove://mcp/approval-workflow';

    private const APPROVAL_GUIDE = <<<'MARKDOWN'
        # Metricove MCP write workflow

        1. Read the current record with a read tool. Use ids and version numbers from the result.
        2. Call one write tool. It validates the arguments and rechecks module access and record visibility. By default it stores an encrypted preview that expires after ten minutes. A module configured for direct writes executes immediately and records the token, module, action and payload in the audit log.
        3. For previews, the token owner reviews the complete proposed change in Metricove (Profile, Integrations) and approves or rejects it. An agent cannot approve its own preview. Delete actions continue to require approval unless explicitly disabled in the profile or token settings.
        4. After approval call `complete_approved_mcp_change` (skip this when the token completes on approval; read `get_approved_mcp_change_status` instead) (or `complete_approved_utility_reading` for utility readings) with the `preview_id` and a fresh UUID `idempotency_key`. Reuse the same key only to retry the same call.
        5. Access is checked again at every step. Revoked tokens, suspended members, disabled modules and changed permissions stop the operation.

        Never put secrets in tool arguments. Private records stay private; tools return only what the token owner may see.
        MARKDOWN;

    public function __invoke(
        Request $request,
        AssistantToolRegistry $registry,
        UtilityReadingMcpService $actions,
        McpAccessService $access,
        McpWriteWorkflowRegistry $writeRegistry,
        McpWriteWorkflowService $writeWorkflows,
        McpDomainReadWorkflowRegistry $domainReadRegistry,
        McpApiReference $apiReference,
        HouseholdSearchService $householdSearch,
        McpActivityRecorder $activityRecorder,
        McpHouseholdOverview $overview,
    ): Response {
        $psrFactory = new Psr17Factory;
        $requestFactory = new PsrHttpFactory($psrFactory, $psrFactory, $psrFactory, $psrFactory);
        $appUrl = parse_url((string) config('app.url')) ?: [];
        $host = is_string($appUrl['host'] ?? null) ? strtolower($appUrl['host']) : 'localhost';
        $origin = (is_string($appUrl['scheme'] ?? null) ? $appUrl['scheme'] : 'http').'://'.$host
            .(isset($appUrl['port']) ? ':'.$appUrl['port'] : '');
        $allowedOrigins = array_values(array_unique(array_map(
            fn (string $allowedOrigin): string => rtrim(strtolower($allowedOrigin), '/'),
            array_filter([$origin, ...config('mcp.allowed_origins', [])], 'is_string'),
        )));
        $middleware = [
            new CorsMiddleware($allowedOrigins, ['POST']),
            new DnsRebindingProtectionMiddleware(array_values(array_unique([$host, 'localhost', '127.0.0.1', '[::1]'])), $allowedOrigins),
        ];

        if ($request->isMethod('OPTIONS')) {
            $emptyServer = Server::builder()->setServerInfo('Metricove', '0.1.0')->buildStateless();
            $transport = new StatelessHttpTransport($emptyServer, $psrFactory, $psrFactory, middleware: $middleware);

            return $this->httpResponse($transport->handle($requestFactory->createRequest($request)));
        }

        $token = $request->attributes->get(McpAccessToken::class);
        abort_unless($token instanceof McpAccessToken, 401);
        $actor = $token->user()->first();
        abort_unless($actor !== null && $actor->is_active, 401);
        $scopes = array_values(array_intersect($token->scopes ?? [], $access->allowedScopes($actor, $token)));

        $server = Server::builder()
            ->setServerInfo(
                'Metricove',
                (string) config('scramble.info.version', '0.1.0'),
                'Permission-scoped household data tools with human-approved writes. Call tools/list to discover the current tool names, descriptions and input schemas available to this token. Tool availability follows current permissions and module settings.',
            );

        $server->addResource(
            fn () => $apiReference->read(),
            McpApiReference::URI,
            'metricove_http_api',
            'Metricove HTTP API reference',
            'Current OpenAPI contract generated from Laravel routes and validation. It documents the session-authenticated HTTP API; this MCP bearer token authorizes only the registered MCP tools exposed to it.',
            'application/json',
        );

        $server->addResource(
            fn (): string => self::APPROVAL_GUIDE,
            self::APPROVAL_GUIDE_URI,
            'metricove_approval_workflow',
            'How Metricove MCP writes work',
            'Plain-language guide to the preview, human approval and completion flow for write tools, with the rules an agent must follow.',
            'text/markdown',
        );

        $resourceReads = [
            'metricove://mcp/household-overview' => ['household_overview', ['core:profile:view']],
            'metricove://mcp/current-meal-plan-week' => ['list_meal_plan_week', ['meal_planning:view', 'recipes:view']],
            'metricove://mcp/pantry-snapshot' => ['list_visible_pantry_items', ['pantry:view']],
            'metricove://mcp/open-tasks' => ['list_visible_tasks', ['tasks:view']],
        ];
        foreach ($resourceReads as $uri => [$readName, $requiredScopes]) {
            if (array_diff($requiredScopes, $scopes) !== []) {
                continue;
            }
            $server->addResource(
                function () use ($readName, $actor, $scopes, $registry, $domainReadRegistry, $overview): string {
                    /** @var User $resourceActor */
                    $resourceActor = $actor;
                    if ($readName === 'household_overview') {
                        return json_encode($overview->read($resourceActor, $scopes), JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT);
                    }
                    $args = $readName === 'list_meal_plan_week' ? ['week_start' => now()->startOfWeek()->toDateString()] : [];
                    try {
                        $result = $domainReadRegistry->execute($readName, $resourceActor, $args);
                    } catch (\InvalidArgumentException $exception) {
                        $result = $registry->execute($resourceActor, $readName, $args);
                    }

                    return json_encode($result, JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT);
                },
                $uri,
                str_replace(['metricove://mcp/', '-'], ['', '_'], $uri),
                ucfirst(str_replace('-', ' ', substr($uri, strlen('metricove://mcp/')))),
                'Permission-filtered read-only data for the token owner.',
                'application/json',
            );
        }

        if (in_array('meal_planning:view', $scopes, true) && in_array('recipes:view', $scopes, true) && in_array('shopping:create', $scopes, true)) {
            $server->addPrompt(
                fn (): array => [['role' => 'user', 'content' => 'Plan meals for the current week using list_meal_plan_week and available recipe reads. Check pantry with list_visible_pantry_items and existing lists with list_visible_shopping_lists. Prepare a shopping list only with the matching preview_* tool. Show the preview and wait for explicit approval in Metricove before completing the write with complete_approved_mcp_change.']],
                'plan_meals_and_shopping_list', 'Plan meals and shopping', 'Plan this week using visible meals, recipes and pantry, then prepare a shopping list through the approval flow.',
            );
        }
        if (in_array('utilities:view', $scopes, true) && in_array('utilities:create', $scopes, true)) {
            $server->addPrompt(
                fn (): array => [['role' => 'user', 'content' => 'Run a monthly meter reading round. Use list_visible_utility_meters and the relevant reading history tools, then ask me for any missing readings. Prepare each entry with preview_utility_reading and wait for approval in Metricove before calling complete_approved_utility_reading with a fresh UUID idempotency key.']],
                'monthly_meter_reading_round', 'Monthly meter reading round', 'Review visible meters and prepare readings for explicit approval.',
            );
        }
        if (in_array('vehicles:view', $scopes, true)) {
            $server->addPrompt(
                fn (): array => [['role' => 'user', 'content' => 'Check visible vehicle costs for the current year with show_visible_vehicle_cost_comparison and inspect relevant records with list_visible_vehicle_records. Summarize costs by currency. Propose any changes only with a matching preview_* tool and wait for approval in Metricove before completion.']],
                'vehicle_cost_check', 'Vehicle cost check', 'Review visible vehicle costs and suggest approved follow-ups.',
            );
        }
        if (in_array('pantry:view', $scopes, true) && in_array('pantry:edit', $scopes, true)) {
            $server->addPrompt(
                fn (): array => [['role' => 'user', 'content' => 'Review expiring pantry items using list_visible_pantry_items. Suggest a cleanup plan, then prepare changes only with matching pantry preview_* tools. Show each preview and wait for my explicit approval in Metricove before calling complete_approved_mcp_change.']],
                'pantry_expiry_cleanup', 'Pantry expiry clean-up', 'Review expiring visible pantry items and prepare approved changes.',
            );
        }
        $server->addPrompt(
            fn (): array => [['role' => 'user', 'content' => 'Review my household for the coming week using only the Metricove read tools available to this token. Check open reminders, due tasks, the meal plan week, shopping lists and pantry items that expire soon. Summarize what needs attention, grouped by module, and propose follow-ups. Do not make changes; if a change is useful, name the preview tool you would use and wait for my instruction.']],
            'weekly_household_review',
            'Weekly household review',
            'Read-only review of reminders, tasks, meals, shopping, pantry and budgets across the modules this token can see.',
        );
        $server->addPrompt(
            fn (): array => [['role' => 'user', 'content' => 'I want to change data in Metricove. Look up the current records with the read tools first, then call exactly one matching preview_* tool with typed arguments and the record version where required. Tell me the preview id and ask me to approve it in Metricove under Profile. Only after I confirm that I approved it, call complete_approved_mcp_change with the preview id and a fresh UUID idempotency key. Never retry with a new key after a success.']],
            'propose_change_with_approval',
            'Propose a change for approval',
            'Guides an agent through the preview, human approval and completion flow for write tools.',
        );

        if (($token->tool_profile ?? 'full') === 'full') {
            foreach ($registry->definitionsFor($actor) as $definition) {
                $function = $definition['function'] ?? [];
                $name = $function['name'] ?? null;
                if (! is_string($name)) {
                    continue;
                }
                $module = match ($name) {
                    'summarize_visible_utility_readings' => 'utilities',
                    'summarize_visible_vehicle_odometer_readings' => 'vehicles',
                    'summarize_visible_tracker_entries' => 'tracking',
                    'list_visible_recipes' => 'recipes',
                    'show_visible_meal_plans' => 'meal_planning',
                    'list_visible_pantry_items' => 'pantry',
                    'list_visible_shopping_lists' => 'shopping',
                    'show_visible_analytics' => 'analytics',
                    'list_visible_tasks' => 'tasks',
                    default => null,
                };
                if ($module === null || ! in_array($module.':view', $scopes, true)) {
                    continue;
                }

                $tool = $function;
                $parameters = $tool['parameters'] ?? ['type' => 'object', 'properties' => new \stdClass];
                $server->add(
                    new McpToolSchema(
                        name: $name,
                        title: null,
                        inputSchema: $parameters,
                        description: is_string($tool['description'] ?? null) ? $tool['description'] : null,
                        annotations: new ToolAnnotations(readOnlyHint: true, destructiveHint: false, idempotentHint: true, openWorldHint: false),
                    ),
                    new AssistantReadToolHandler($registry, $token, $module.':view', $name, $access),
                );
            }

            foreach ($domainReadRegistry->all() as $read) {
                if (array_diff($read['scopes'], $scopes) !== []) {
                    continue;
                }

                $server->add(
                    new McpToolSchema(
                        name: $read['name'],
                        title: $read['title'],
                        inputSchema: $read['inputSchema'],
                        description: $read['description'],
                        annotations: new ToolAnnotations(readOnlyHint: true, destructiveHint: false, idempotentHint: true, openWorldHint: false),
                    ),
                    new McpDomainReadToolHandler($domainReadRegistry, $access, $token, $read['name'], $read['scopes']),
                );
            }
        } else {
            $canSearch = count(array_intersect($scopes, ['tracking:view', 'vehicles:view', 'utilities:view', 'recipes:view', 'shopping:view', 'notes:view'])) > 0;
            if ($canSearch) {
                $server->add(new McpToolSchema(name: 'search', title: 'Search visible records', inputSchema: [
                    'type' => 'object', 'properties' => ['query' => ['type' => 'string', 'minLength' => 2, 'maxLength' => 100]], 'required' => ['query'], 'additionalProperties' => false,
                ], description: 'Search visible records across modules available to this token. Returns typed references for get.', annotations: new ToolAnnotations(readOnlyHint: true, destructiveHint: false, idempotentHint: true, openWorldHint: false)),
                    new McpCompactToolHandler($access, $token, 'search', $domainReadRegistry, $householdSearch));
                $server->add(new McpToolSchema(name: 'get', title: 'Get a visible record', inputSchema: [
                    'type' => 'object', 'properties' => ['type' => ['type' => 'string', 'enum' => ['recipes', 'notes', 'vehicles', 'utilities', 'shopping', 'tracking']], 'id' => ['type' => 'integer', 'minimum' => 1]], 'required' => ['type', 'id'], 'additionalProperties' => false,
                ], description: 'Fetch one visible record using its typed reference from search.', annotations: new ToolAnnotations(readOnlyHint: true, destructiveHint: false, idempotentHint: true, openWorldHint: false)),
                    new McpCompactToolHandler($access, $token, 'get', $domainReadRegistry, $householdSearch));
            }
        }

        if (in_array('utilities:create', $scopes, true)) {
            $server->add(
                new McpToolSchema(
                    name: 'preview_utility_reading',
                    title: 'Preview a utility reading',
                    inputSchema: [
                        'type' => 'object',
                        'properties' => [
                            'meter_id' => ['type' => 'integer'],
                            'reading_date' => ['type' => 'string', 'format' => 'date'],
                            'value' => ['type' => 'string', 'pattern' => '^(0|[1-9][0-9]{0,13})(\\.[0-9]{1,6})?$'],
                            'note' => ['type' => 'string', 'maxLength' => 2000],
                        ],
                        'required' => ['meter_id', 'reading_date', 'value'],
                        'additionalProperties' => false,
                    ],
                    description: 'Prepare a utility reading for the account owner to review in Metricove. This tool does not write the reading.',
                    annotations: new ToolAnnotations(readOnlyHint: false, destructiveHint: false, idempotentHint: false, openWorldHint: false),
                ),
                new UtilityReadingPreviewToolHandler($actions, $token),
            );
            $server->add(
                new McpToolSchema(
                    name: 'complete_approved_utility_reading',
                    title: 'Complete an approved utility reading',
                    inputSchema: [
                        'type' => 'object',
                        'properties' => [
                            'preview_id' => ['type' => 'string', 'format' => 'uuid'],
                            'idempotency_key' => ['type' => 'string', 'format' => 'uuid'],
                        ],
                        'required' => ['preview_id', 'idempotency_key'],
                        'additionalProperties' => false,
                    ],
                    description: 'Save a utility reading only after its owner approved the preview in Metricove. Reuse the same idempotency key for a retry.',
                    annotations: new ToolAnnotations(readOnlyHint: false, destructiveHint: false, idempotentHint: true, openWorldHint: false),
                ),
                new UtilityReadingCompleteToolHandler($actions, $token),
            );
        }

        $hasWriteTool = false;
        $batchTools = [];
        foreach ($writeRegistry->all() as $workflow) {
            $candidateScopes = $workflow['module'] === 'reminders'
                ? ['core:reminders:edit']
                : array_map(fn (string $capability): string => $workflow['module'].':'.$capability, $workflow['capabilities']);
            $hasScope = array_intersect($candidateScopes, $scopes) !== [];
            if (! $hasScope || array_diff($workflow['required_scopes'], $scopes) !== []) {
                continue;
            }
            $hasWriteTool = true;
            $batchTools[] = $workflow['name'];
            $name = substr($workflow['name'], strlen('preview_'));
            $server->add(
                new McpToolSchema(
                    name: $workflow['name'],
                    title: $workflow['title'],
                    inputSchema: $workflow['inputSchema'],
                    description: $workflow['description'],
                    annotations: new ToolAnnotations(readOnlyHint: false, destructiveHint: false, idempotentHint: false, openWorldHint: false),
                ),
                new McpWriteToolHandler($writeWorkflows, $token, $name),
            );
        }

        if ($hasWriteTool) {
            $server->add(
                new McpToolSchema(
                    name: 'preview_batch',
                    title: 'Prepare several changes as one approval',
                    inputSchema: [
                        'type' => 'object',
                        'properties' => [
                            'operations' => [
                                'type' => 'array',
                                'minItems' => 1,
                                'maxItems' => McpWriteWorkflowService::BATCH_LIMIT,
                                'items' => [
                                    'type' => 'object',
                                    'properties' => [
                                        'workflow' => ['type' => 'string', 'enum' => $batchTools],
                                        'arguments' => ['type' => 'object'],
                                    ],
                                    'required' => ['workflow', 'arguments'],
                                    'additionalProperties' => false,
                                ],
                            ],
                        ],
                        'required' => ['operations'],
                        'additionalProperties' => false,
                    ],
                    description: 'Prepare up to '.McpWriteWorkflowService::BATCH_LIMIT.' changes from the preview_* tools in this token as one unit. The owner approves them together and completion applies all of them in one transaction or none. Each operation uses the arguments of its preview_* tool, including expected_version where required.',
                    annotations: new ToolAnnotations(readOnlyHint: false, destructiveHint: false, idempotentHint: false, openWorldHint: false),
                ),
                new McpWriteBatchToolHandler($writeWorkflows, $token),
            );
            $server->add(
                new McpToolSchema(
                    name: 'complete_approved_mcp_change',
                    title: 'Complete an approved Metricove change',
                    inputSchema: [
                        'type' => 'object',
                        'properties' => [
                            'preview_id' => ['type' => 'string', 'format' => 'uuid'],
                            'idempotency_key' => ['type' => 'string', 'format' => 'uuid'],
                        ],
                        'required' => ['preview_id', 'idempotency_key'],
                        'additionalProperties' => false,
                    ],
                    description: 'Complete a pending change only after its owner approved it in Metricove. Reuse the same idempotency key for a retry.',
                    annotations: new ToolAnnotations(readOnlyHint: false, destructiveHint: false, idempotentHint: true, openWorldHint: false),
                ),
                new McpWriteCompleteToolHandler($writeWorkflows, $token),
            );
            $server->add(
                new McpToolSchema(
                    name: 'get_approved_mcp_change_status',
                    title: 'Read the status of a Metricove change',
                    inputSchema: [
                        'type' => 'object',
                        'properties' => ['preview_id' => ['type' => 'string', 'format' => 'uuid']],
                        'required' => ['preview_id'],
                        'additionalProperties' => false,
                    ],
                    description: 'Read whether a change prepared with this token is pending, approved, rejected, expired or completed. Tokens set to complete on approval finish the change themselves once the owner approves it.',
                    annotations: new ToolAnnotations(readOnlyHint: true, destructiveHint: false, idempotentHint: true, openWorldHint: false),
                ),
                new McpWriteStatusToolHandler($writeWorkflows, $token),
            );
        }

        $psrRequest = $requestFactory->createRequest($request)
            ->withAttribute(AccessToken::class, $request->attributes->get(AccessToken::class));
        $toolMetadata = ['show_current_member_profile' => ['core', 'read'], 'search' => ['core', 'read'], 'get' => ['core', 'read'], 'preview_utility_reading' => ['utilities', 'write'], 'complete_approved_utility_reading' => ['utilities', 'write'], 'complete_approved_mcp_change' => ['core', 'write'], 'get_approved_mcp_change_status' => ['core', 'read'], 'preview_batch' => ['core', 'write']];
        foreach ($domainReadRegistry->all() as $read) {
            $toolMetadata[$read['name']] = [$read['module'], 'read'];
        }
        foreach ($writeRegistry->all() as $workflow) {
            $toolMetadata[$workflow['name']] = [$workflow['module'], 'write'];
        }
        $transport = new StreamableHttpTransport(
            $psrRequest,
            $psrFactory,
            $psrFactory,
            middleware: $middleware,
        );
        $psrResponse = $server->build()->run($transport);

        // Record only the registered tool name and outcome. Never retain MCP arguments or result payloads.
        try {
            $payload = json_decode((string) $request->getContent(), true);
            $messages = is_array($payload) && array_is_list($payload) ? $payload : [$payload];
            $responseBody = $psrResponse->getBody();
            $responsePayload = json_decode((string) $responseBody, true);
            if ($responseBody->isSeekable()) {
                $responseBody->rewind();
            }
            $responseMessages = is_array($responsePayload) && array_is_list($responsePayload) ? $responsePayload : [$responsePayload];
            foreach ($messages as $index => $message) {
                if (! is_array($message) || ($message['method'] ?? null) !== 'tools/call') {
                    continue;
                }
                $tool = $message['params']['name'] ?? null;
                if (is_string($tool)) {
                    $responseMessage = $responseMessages[$index] ?? $responsePayload;
                    // A protocol-level error for a registered tool means this token may not call it; a tool-level isError is a failed run.
                    $protocolError = is_array($responseMessage) && isset($responseMessage['error']);
                    $toolError = is_array($responseMessage) && ($responseMessage['result']['isError'] ?? false);
                    $result = match (true) {
                        ! isset($toolMetadata[$tool]) => 'error',
                        $protocolError => 'denied',
                        $toolError => 'error',
                        default => 'success',
                    };
                    [$module, $type] = $toolMetadata[$tool] ?? ['core', 'read'];
                    $activityRecorder->record($token, $tool, $module, $type, $result);
                }
            }
        } catch (\Throwable) {
            // Activity recording must not affect the MCP response.
        }

        return $this->httpResponse($psrResponse);
    }

    private function httpResponse(ResponseInterface $response): Response
    {
        $httpResponse = (new HttpFoundationFactory)->createResponse($response);
        $httpResponse->headers->set('Cache-Control', 'no-store');
        $httpResponse->headers->set('X-Content-Type-Options', 'nosniff');

        return $httpResponse;
    }
}
