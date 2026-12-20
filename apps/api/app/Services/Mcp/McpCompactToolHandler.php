<?php

namespace App\Services\Mcp;

use App\Models\McpAccessToken;
use App\Services\Search\HouseholdSearchService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Validation\ValidationException;
use Mcp\Server\ClientGateway;
use Mcp\Server\Exception\ToolCallException;
use Mcp\Server\Handler\ToolHandlerInterface;

class McpCompactToolHandler implements ToolHandlerInterface
{
    private const GET_READS = [
        'recipes' => ['recipes:view', 'show_visible_recipe', 'recipe_id'],
        'notes' => ['notes:view', 'show_visible_note', 'note_id'],
        'vehicles' => ['vehicles:view', 'show_visible_vehicle', 'vehicle_id'],
        'utilities' => ['utilities:view', 'show_visible_utility_meter', 'meter_id'],
        'shopping' => ['shopping:view', 'show_visible_shopping_list', 'list_id'],
        'tracking' => ['tracking:view', 'show_visible_tracker_schema', 'tracker_id'],
    ];

    public function __construct(
        private readonly McpAccessService $access,
        private readonly McpAccessToken $token,
        private readonly string $name,
        private readonly McpDomainReadWorkflowRegistry $reads,
        private readonly HouseholdSearchService $search,
    ) {}

    public function execute(array $arguments, ClientGateway $gateway): mixed
    {
        try {
            if ($this->name === 'search') {
                $query = $arguments['query'] ?? null;
                if (! is_string($query) || mb_strlen(trim($query)) < 2 || mb_strlen($query) > 100 || array_diff(array_keys($arguments), ['query']) !== []) {
                    throw new ToolCallException('The requested Metricove data is unavailable.');
                }

                $searchScope = collect(self::GET_READS)->pluck(0)->first(fn (string $scope): bool => in_array($scope, $this->token->scopes ?? [], true));
                if ($searchScope === null) {
                    throw new ToolCallException('The requested Metricove data is unavailable.');
                }

                return $this->access->withAuthorizedToken($this->token, $searchScope, function ($actor) use ($query): array {
                    $scopes = $this->access->allowedScopes($actor, $this->token);
                    $refs = [];
                    foreach ($this->search->search($actor, $query) as $record) {
                        if (isset(self::GET_READS[$record['type']]) && in_array(self::GET_READS[$record['type']][0], $scopes, true)) {
                            $refs[] = ['type' => $record['type'], 'id' => $record['id'], 'title' => $record['title']];
                        }
                    }

                    return ['records' => $refs];
                });
            }

            $type = $arguments['type'] ?? null;
            $id = $arguments['id'] ?? null;
            if (array_diff(array_keys($arguments), ['type', 'id']) !== [] || ! is_string($type) || ! isset(self::GET_READS[$type]) || ! is_int($id) || $id < 1) {
                throw new ToolCallException('The requested Metricove data is unavailable.');
            }
            [$scope, $read, $key] = self::GET_READS[$type];

            return $this->access->withAuthorizedToken($this->token, $scope, fn ($actor): array => $this->reads->execute($read, $actor, [$key => $id]));
        } catch (AuthorizationException|ModelNotFoundException|ValidationException) {
            throw new ToolCallException('The requested Metricove data is unavailable.');
        }
    }
}
