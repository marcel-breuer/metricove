<?php

namespace App\Http\Controllers\Api;

use App\Exceptions\ModuleDisabled;
use App\Http\Controllers\Controller;
use App\Models\McpAccessToken;
use App\Models\McpActivityLog;
use App\Models\User;
use App\Services\Mcp\McpAccessService;
use App\Services\Mcp\McpHumanApprovalService;
use App\Services\Mcp\McpModulePermissionService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

class McpAccessController extends Controller
{
    public function activity(Request $request): JsonResponse
    {
        $user = $this->actor($request);
        $validated = $request->validate([
            'token' => ['sometimes', 'integer', 'min:1'],
            'module' => ['sometimes', 'string', 'max:64'],
            'type' => ['sometimes', 'in:read,write'],
            'page' => ['sometimes', 'integer', 'min:1'],
        ]);
        $query = McpActivityLog::query()->where('user_id', $user->id)
            ->select(['id', 'mcp_access_token_id', 'tool_name', 'module', 'type', 'result', 'created_at']);
        if (isset($validated['token'])) {
            $query->where('mcp_access_token_id', $validated['token']);
        }
        if (isset($validated['module'])) {
            $query->where('module', $validated['module']);
        }
        if (isset($validated['type'])) {
            $query->where('type', $validated['type']);
        }

        return response()->json($query->latest('created_at')->paginate(25), 200, ['Cache-Control' => 'no-store']);
    }

    public function index(Request $request, McpAccessService $access, McpHumanApprovalService $actions): JsonResponse
    {
        $user = $this->actor($request);
        $tokens = McpAccessToken::query()
            ->where('user_id', $user->id)
            ->orderByDesc('created_at')
            ->get()
            ->map(fn (McpAccessToken $token): array => $access->presentToken($token))
            ->all();

        return response()->json([
            'endpoint' => url('/api/mcp'),
            'allowed_scopes' => $access->allowedScopes($user),
            'module_permissions' => $access->modulePermissionsFor($user),
            'tokens' => $tokens,
            'actions' => $actions->pendingFor($user),
            'authorization' => 'Metricove user-managed bearer tokens; OAuth authorization-server discovery is not provided.',
        ], 200, ['Cache-Control' => 'no-store']);
    }

    public function store(Request $request, McpAccessService $access): JsonResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'scopes' => ['required', 'array', 'min:1', 'max:80'],
            'scopes.*' => ['required', 'string', 'distinct'],
            'expires_in_days' => ['present', 'nullable', 'integer', 'min:1', 'max:365'],
            'permission_overrides' => ['sometimes', 'array'],
            'tool_profile' => ['sometimes', 'in:compact,full'],
            'complete_on_approval' => ['sometimes', 'boolean'],
            'permission_overrides.*' => ['array:level,approvals'],
            'permission_overrides.*.level' => ['sometimes', 'in:no_access,read_only,write_with_approval,write_without_approval'],
            'permission_overrides.*.approvals' => ['sometimes', 'array:create,update,delete'],
            'permission_overrides.*.approvals.*' => ['boolean'],
        ]);

        foreach (array_keys($validated['permission_overrides'] ?? []) as $module) {
            if (! in_array($module, McpModulePermissionService::MODULES, true)) {
                return response()->json(['message' => 'The selected MCP module is invalid.'], 422);
            }
        }

        $created = $access->createToken(
            $this->actor($request),
            $validated['name'],
            $validated['scopes'],
            $validated['expires_in_days'] === null ? null : (int) $validated['expires_in_days'],
            $validated['permission_overrides'] ?? [],
            $validated['tool_profile'] ?? 'full',
            (bool) ($validated['complete_on_approval'] ?? false),
        );

        return response()->json([
            'token' => $access->presentToken($created['token']),
            'secret' => $created['secret'],
            'message' => 'Copy this token now. It will not be shown again.',
        ], 201, ['Cache-Control' => 'no-store']);
    }

    public function updatePermissions(Request $request, McpAccessService $access): JsonResponse
    {
        $validated = $request->validate([
            'module_permissions' => ['required', 'array'],
            'module_permissions.*' => ['array:level,approvals'],
            'module_permissions.*.level' => ['required', 'in:no_access,read_only,write_with_approval,write_without_approval'],
            'module_permissions.*.approvals' => ['sometimes', 'array:create,update,delete'],
            'module_permissions.*.approvals.*' => ['boolean'],
        ]);
        $user = $this->actor($request);
        $settings = $validated['module_permissions'];
        foreach (array_keys($settings) as $module) {
            abort_unless(in_array($module, McpModulePermissionService::MODULES, true), 422, 'The selected MCP module is invalid.');
        }

        $access->updateModulePermissions($user, $settings);

        return response()->json(['module_permissions' => $access->modulePermissionsFor($user->fresh())], 200, ['Cache-Control' => 'no-store']);
    }

    public function destroy(Request $request, int $token, McpAccessService $access): JsonResponse
    {
        $access->revokeToken($this->actor($request), $token);

        return response()->json(['message' => 'MCP token revoked.'], 200, ['Cache-Control' => 'no-store']);
    }

    public function approve(Request $request, string $preview, McpHumanApprovalService $actions): JsonResponse
    {
        $actions->approve($this->actor($request), $preview);

        return response()->json(['message' => 'The MCP action is approved.'], 200, ['Cache-Control' => 'no-store']);
    }

    public function reject(Request $request, string $preview, McpHumanApprovalService $actions): JsonResponse
    {
        $actions->reject($this->actor($request), $preview);

        return response()->json(['message' => 'The MCP action was rejected.'], 200, ['Cache-Control' => 'no-store']);
    }

    public function bulkDecide(Request $request, McpHumanApprovalService $actions): JsonResponse
    {
        $validated = $request->validate([
            'decision' => ['required', 'in:approve,reject'],
            'preview_ids' => ['required', 'array', 'min:1', 'max:50'],
            'preview_ids.*' => ['required', 'uuid'],
        ]);
        $user = $this->actor($request);
        $results = [];
        foreach (array_values(array_unique($validated['preview_ids'])) as $previewId) {
            try {
                $actions->{$validated['decision']}($user, $previewId);
                $results[] = ['id' => $previewId, 'status' => $validated['decision'] === 'approve' ? 'approved' : 'rejected'];
            } catch (ModelNotFoundException) {
                $results[] = ['id' => $previewId, 'status' => 'not_found'];
            } catch (ModuleDisabled) {
                $results[] = ['id' => $previewId, 'status' => 'disabled'];
            } catch (AuthorizationException $exception) {
                $status = str_contains($exception->getMessage(), 'no longer awaiting') ? 'unavailable' : 'forbidden';
                $results[] = ['id' => $previewId, 'status' => $status];
            } catch (ValidationException) {
                $results[] = ['id' => $previewId, 'status' => 'invalid'];
            }
        }

        return response()->json(['results' => $results], 200, ['Cache-Control' => 'no-store']);
    }

    private function actor(Request $request): User
    {
        $actor = $request->user('web');
        abort_unless($actor instanceof User, 401);

        return $actor;
    }
}
