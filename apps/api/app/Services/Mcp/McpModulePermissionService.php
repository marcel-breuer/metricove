<?php

namespace App\Services\Mcp;

use App\Models\McpAccessToken;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;

class McpModulePermissionService
{
    /** @var list<string> */
    public const MODULES = [
        'recipes', 'meal_planning', 'pantry', 'shopping', 'vehicles', 'notes',
        'tasks', 'tracking', 'utilities', 'receipts', 'reminders', 'analytics',
    ];

    /** @return array<string, array{level: string, approvals: array<string, bool>}> */
    public function defaults(): array
    {
        $settings = [];
        foreach (self::MODULES as $module) {
            $settings[$module] = ['level' => 'write_with_approval', 'approvals' => ['delete' => true]];
        }

        return $settings;
    }

    /** @return array<string, array{level: string, approvals: array<string, bool>}> */
    public function settings(User $user, ?McpAccessToken $token = null): array
    {
        $settings = array_replace_recursive($this->defaults(), $user->mcp_module_permissions ?? []);
        if ($token !== null) {
            foreach ($token->permission_overrides ?? [] as $module => $override) {
                if (isset($settings[$module])) {
                    $settings[$module] = array_replace_recursive($settings[$module], $override);
                }
            }
        }

        return $settings;
    }

    public function authorizeScope(User $user, string $scope, ?McpAccessToken $token = null): void
    {
        [$module, $capability] = match ($scope) {
            'core:reminders:view' => ['reminders', 'view'],
            'core:reminders:edit' => ['reminders', 'edit'],
            default => array_pad(explode(':', $scope, 2), 2, null),
        };
        if (! in_array($module, self::MODULES, true)) {
            return;
        }

        $level = $this->settings($user, $token)[$module]['level'];
        if ($level === 'no_access' || ($capability !== 'view' && $level === 'read_only')) {
            throw new AuthorizationException($level === 'read_only'
                ? 'This MCP module is configured as read-only; write tools are not permitted.'
                : 'MCP access to this module is disabled in your profile settings.');
        }
    }

    public function canListScope(User $user, string $scope, ?McpAccessToken $token = null): bool
    {
        $module = str_starts_with($scope, 'core:reminders:') ? 'reminders' : explode(':', $scope, 2)[0];

        return ! in_array($module, self::MODULES, true) || $this->settings($user, $token)[$module]['level'] !== 'no_access';
    }

    public function requiresApproval(User $user, McpAccessToken $token, string $module, string $action): bool
    {
        $settings = $this->settings($user, $token)[$module] ?? ['level' => 'write_with_approval', 'approvals' => []];
        if ($settings['level'] !== 'write_without_approval') {
            return true;
        }

        return $settings['approvals'][$action] ?? ($action === 'delete');
    }

    public function actionType(string $workflowName): string
    {
        $name = strtolower($workflowName);
        if (str_starts_with($name, 'delete_') || str_starts_with($name, 'remove_') || str_starts_with($name, 'unfavorite_')) {
            return 'delete';
        }
        foreach (['update_', 'complete_', 'cook_', 'favorite_', 'adjust_', 'correct_', 'move_', 'set_', 'archive_', 'reorder_', 'dismiss_', 'mark_', 'snooze_'] as $prefix) {
            if (str_starts_with($name, $prefix)) {
                return 'update';
            }
        }

        return 'create';
    }
}
