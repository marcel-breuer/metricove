<?php

namespace App\Services\Mcp;

use App\Models\McpAccessToken;
use App\Models\McpActivityLog;
use Illuminate\Support\Facades\Log;
use Throwable;

class McpActivityRecorder
{
    public function record(McpAccessToken $token, string $tool, string $module, string $type, string $result): void
    {
        try {
            McpActivityLog::query()->create([
                'mcp_access_token_id' => $token->id,
                'user_id' => $token->user_id,
                'tool_name' => mb_substr($tool, 0, 120),
                'module' => mb_substr($module, 0, 64),
                'type' => $type,
                'result' => in_array($result, ['success', 'denied', 'error'], true) ? $result : 'error',
            ]);
        } catch (Throwable $exception) {
            Log::warning('MCP activity could not be recorded.', ['exception' => $exception::class]);
        }
    }
}
