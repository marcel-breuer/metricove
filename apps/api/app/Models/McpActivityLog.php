<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class McpActivityLog extends Model
{
    public $timestamps = false;

    protected $fillable = ['mcp_access_token_id', 'user_id', 'tool_name', 'module', 'type', 'result', 'created_at'];

    protected function casts(): array
    {
        return ['created_at' => 'immutable_datetime'];
    }

    public function token(): BelongsTo
    {
        return $this->belongsTo(McpAccessToken::class, 'mcp_access_token_id');
    }
}
