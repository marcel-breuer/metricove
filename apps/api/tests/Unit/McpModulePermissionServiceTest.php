<?php

namespace Tests\Unit;

use App\Models\McpAccessToken;
use App\Models\User;
use App\Services\Mcp\McpModulePermissionService;
use Tests\TestCase;

class McpModulePermissionServiceTest extends TestCase
{
    public function test_deletes_require_approval_by_default_and_token_override_can_explicitly_disable_it(): void
    {
        $service = new McpModulePermissionService;
        $member = (new User)->forceFill(['mcp_module_permissions' => [
            'recipes' => ['level' => 'write_without_approval'],
        ]]);
        $token = (new McpAccessToken)->forceFill(['permission_overrides' => null]);

        $this->assertFalse($service->requiresApproval($member, $token, 'recipes', 'create'));
        $this->assertTrue($service->requiresApproval($member, $token, 'recipes', 'delete'));

        $token->forceFill(['permission_overrides' => [
            'recipes' => ['approvals' => ['delete' => false]],
        ]]);
        $this->assertFalse($service->requiresApproval($member, $token, 'recipes', 'delete'));
    }
}
