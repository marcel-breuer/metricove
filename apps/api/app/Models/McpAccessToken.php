<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $user_id
 * @property string $name
 * @property list<string>|null $scopes
 * @property array<string, array{level?: string, approvals?: array<string, bool>}>|null $permission_overrides
 * @property string $tool_profile
 * @property string|null $expires_at
 * @property string|null $revoked_at
 * @property string|null $last_used_at
 */
class McpAccessToken extends Model
{
    protected $fillable = [
        'user_id',
        'name',
        'token_hash',
        'scopes',
        'expires_at',
        'revoked_at',
        'last_used_at',
        'permission_overrides',
        'tool_profile',
        'complete_on_approval',
    ];

    protected function casts(): array
    {
        return [
            'scopes' => 'array',
            'expires_at' => 'immutable_datetime',
            'revoked_at' => 'immutable_datetime',
            'last_used_at' => 'immutable_datetime',
            'permission_overrides' => 'array',
            'complete_on_approval' => 'boolean',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function isUsable(): bool
    {
        return $this->revoked_at === null && ($this->expires_at === null || $this->expires_at->isFuture());
    }
}
