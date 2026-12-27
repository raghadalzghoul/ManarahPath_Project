<?php

namespace App\Policies;

use App\Models\SkillGap;
use App\Models\User;

/** A skill gap belongs to its owner only. */
class SkillGapPolicy
{
    public function delete(User $user, SkillGap $gap): bool
    {
        return $gap->user_id === $user->id;
    }
}
