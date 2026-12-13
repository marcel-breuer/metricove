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

class UtilityReadingPreviewToolHandler implements ToolHandlerInterface
{
    public function __construct(
        private readonly UtilityReadingMcpService $actions,
        private readonly McpAccessToken $token,
    ) {}

    public function execute(array $arguments, ClientGateway $gateway): mixed
    {
        try {
            return $this->actions->preview($this->token, $arguments);
        } catch (AuthorizationException $exception) {
            if (str_contains($exception->getMessage(), 'read-only')) {
                throw new ToolCallException('This module is configured as read-only. Change its MCP permission in Profile settings to use write tools.');
            }
            throw new ToolCallException('The utility reading preview is unavailable. Check current Metricove permissions and reading details.');
        } catch (ModuleDisabled|ModelNotFoundException|ValidationException) {
            throw new ToolCallException('The utility reading preview is unavailable. Check current Metricove permissions and reading details.');
        }
    }
}
