<?php

namespace App\Services\Mcp;

use App\Models\McpAccessToken;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Validation\ValidationException;
use Mcp\Server\ClientGateway;
use Mcp\Server\Exception\ToolCallException;
use Mcp\Server\Handler\ToolHandlerInterface;

class McpWriteStatusToolHandler implements ToolHandlerInterface
{
    public function __construct(
        private readonly McpWriteWorkflowService $workflows,
        private readonly McpAccessToken $token,
    ) {}

    public function execute(array $arguments, ClientGateway $gateway): mixed
    {
        if (array_keys($arguments) !== ['preview_id'] || ! is_string($arguments['preview_id'])) {
            throw new ToolCallException('The approved change identifier is invalid.');
        }

        try {
            return $this->workflows->status($this->token, $arguments['preview_id']);
        } catch (ModelNotFoundException|ValidationException) {
            throw new ToolCallException('The change was not found for this token.');
        }
    }
}
