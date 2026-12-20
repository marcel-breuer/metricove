<?php

namespace App\Services\Mcp;

use App\Exceptions\ModuleDisabled;
use App\Models\McpAccessToken;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Validation\ValidationException;
use Mcp\Server\ClientGateway;
use Mcp\Server\Exception\ToolCallException;
use Mcp\Server\Handler\ToolHandlerInterface;

class McpWriteBatchToolHandler implements ToolHandlerInterface
{
    public function __construct(
        private readonly McpWriteWorkflowService $workflows,
        private readonly McpAccessToken $token,
    ) {}

    public function execute(array $arguments, ClientGateway $gateway): mixed
    {
        if (array_keys($arguments) !== ['operations'] || ! is_array($arguments['operations'])) {
            throw new ToolCallException('The batch needs an operations list.');
        }

        try {
            return $this->workflows->previewBatch($this->token, json_decode(json_encode($arguments['operations'], JSON_THROW_ON_ERROR), true, flags: JSON_THROW_ON_ERROR));
        } catch (AuthorizationException $exception) {
            if (str_contains($exception->getMessage(), 'read-only')) {
                throw new ToolCallException('A module in this batch is configured as read-only. Change its MCP permission in Profile settings to use write tools.');
            }
            throw new ToolCallException('The batch is unavailable. Check current Metricove permissions and the supplied details; nothing was changed.');
        } catch (ModuleDisabled|ModelNotFoundException|ValidationException) {
            throw new ToolCallException('The batch is unavailable. Check current Metricove permissions and the supplied details; nothing was changed.');
        }
    }
}
