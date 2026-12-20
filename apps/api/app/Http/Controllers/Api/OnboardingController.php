<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\ModuleUserPermission;
use App\Models\User;
use App\Services\Modules\ModuleStateService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class OnboardingController extends Controller
{
    /**
     * Return the signed-in member's permission-filtered onboarding steps.
     *
     * @response 200 scenario="Checklist" {"dismissed":false,"steps":[{"key":"shopping","label":"Create your first shopping list","href":"/modules/shopping","done":false}]}
     */
    public function index(Request $request, ModuleStateService $states): JsonResponse
    {
        $user = $request->user('web');
        abort_unless($user instanceof User && $user->is_active, 401);
        $enabled = array_fill_keys($states->enabledKeys(), true);
        $grants = ModuleUserPermission::query()->where('user_id', $user->id)->get()->keyBy('module_key');
        $can = static function (string $module) use ($enabled, $grants): bool {
            $grant = $grants->get($module);

            return isset($enabled[$module]) && $grant instanceof ModuleUserPermission && $grant->can_view;
        };
        $steps = [];
        if ($user->is_admin) {
            $steps[] = ['key' => 'modules', 'label' => 'Choose modules', 'href' => '/admin/modules', 'done' => DB::table('module_states')->where('is_enabled', true)->exists()];
            $steps[] = ['key' => 'invite', 'label' => 'Invite members', 'href' => '/admin/members', 'done' => User::query()->where('id', '!=', $user->id)->exists()];
        }
        foreach ([
            ['utilities', 'meter', 'Add your first meter', '/modules/utilities', 'utility_meters'],
            ['vehicles', 'vehicle', 'Add your first vehicle', '/modules/vehicles', 'vehicles'],
            ['tracking', 'tracker', 'Create your first tracker', '/modules/tracking', 'tracker_definitions'],
            ['shopping', 'shopping', 'Create your first shopping list', '/modules/shopping', 'shopping_lists'],
        ] as [$module, $key, $label, $href, $table]) {
            if ($can($module)) {
                $query = DB::table($table)->where(function ($visible) use ($user): void {
                    $visible->where('owner_user_id', $user->id)->orWhere('is_private', false);
                });
                $steps[] = ['key' => $key, 'label' => $label, 'href' => $href, 'done' => $query->exists()];
            }
        }
        $steps[] = ['key' => 'mcp', 'label' => 'Connect an MCP client', 'href' => '/profile?tab=integrations', 'done' => DB::table('mcp_access_tokens')->where('user_id', $user->id)->whereNull('revoked_at')->where('expires_at', '>', now())->exists()];

        return response()->json(['dismissed' => $user->onboarding_dismissed_at !== null, 'steps' => $steps]);
    }

    /**
     * Dismiss or reopen this member's onboarding checklist.
     *
     * @bodyParam dismissed boolean required Whether to hide the checklist. Example: true
     *
     * @response 200 {"dismissed":true}
     */
    public function update(Request $request): JsonResponse
    {
        $user = $request->user('web');
        abort_unless($user instanceof User && $user->is_active, 401);
        $dismissed = $request->input('dismissed');
        if (! is_bool($dismissed)) {
            throw ValidationException::withMessages(['dismissed' => 'The dismissed field must be true or false.']);
        }
        $user->forceFill(['onboarding_dismissed_at' => $dismissed ? now() : null])->save();

        return response()->json(['dismissed' => $dismissed]);
    }
}
