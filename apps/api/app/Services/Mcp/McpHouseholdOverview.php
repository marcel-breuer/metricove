<?php

namespace App\Services\Mcp;

use App\Models\ModuleUserPermission;
use App\Models\User;
use App\Services\Modules\ModuleRegistry;

/** Read-only household summary limited to what the token owner may already see. */
class McpHouseholdOverview
{
    public function __construct(private readonly ModuleRegistry $registry) {}

    /**
     * @param  list<string>  $scopes  Scopes the token currently holds; modules follow its `:view` scopes.
     * @return array{member: array{id: int, name: string}, modules: list<array{key: string, label: string}>, members: list<array{id: int, name: string}>}
     */
    public function read(User $actor, array $scopes): array
    {
        $keys = [];
        foreach ($scopes as $scope) {
            [$module, $capability] = array_pad(explode(':', $scope, 2), 2, '');
            if ($capability === 'view' && $this->registry->get($module) !== null) {
                $keys[$module] = true;
            }
        }
        $modules = array_map(
            fn (string $key): array => ['key' => $key, 'label' => $this->registry->get($key)->label],
            array_keys($keys),
        );

        // Members are limited to people who can use a module the token owner can also view.
        $optional = array_values(array_diff(array_keys($keys), ['core']));
        $members = User::query()
            ->where('users.is_active', true)
            ->where(fn ($query) => $query->whereKey($actor->id)->orWhereIn('users.id', ModuleUserPermission::query()
                ->select('user_id')->whereIn('module_key', $optional)->where('can_view', true)))
            ->orderBy('users.name')->orderBy('users.id')->limit(200)
            ->get(['users.id', 'users.name'])
            ->map(fn (User $member): array => ['id' => (int) $member->id, 'name' => $member->name])->all();

        return [
            'member' => ['id' => (int) $actor->id, 'name' => $actor->name],
            'modules' => $modules,
            'members' => $members,
        ];
    }
}
