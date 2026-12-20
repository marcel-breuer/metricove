<?php

namespace App\Policies;

use App\Models\HouseholdAutomation;
use App\Models\User;
use Illuminate\Auth\Access\Response;

class HouseholdAutomationPolicy
{
    public function viewAny(User $actor): bool
    {
        return $actor->is_active;
    }

    public function create(User $actor): bool
    {
        return $actor->is_active;
    }

    public function update(User $actor, HouseholdAutomation $rule): Response
    {
        return $actor->is_active && $actor->id === $rule->owner_user_id
            ? Response::allow()
            : Response::denyAsNotFound();
    }
}
