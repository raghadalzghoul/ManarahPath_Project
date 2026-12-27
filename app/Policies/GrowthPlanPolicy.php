<?php

namespace App\Policies;

use App\Models\GrowthPlan;
use App\Models\User;

/** A learning plan belongs to its owner only. */
class GrowthPlanPolicy
{
    public function view(User $user, GrowthPlan $plan): bool
    {
        return $plan->user_id === $user->id;
    }

    public function update(User $user, GrowthPlan $plan): bool
    {
        return $plan->user_id === $user->id;
    }

    public function delete(User $user, GrowthPlan $plan): bool
    {
        return $plan->user_id === $user->id;
    }
}
