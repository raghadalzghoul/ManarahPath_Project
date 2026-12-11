<?php

namespace App\Policies;

use App\Models\Interview;
use App\Models\User;

/**
 * Who can do what with an interview.
 * Laravel finds this class automatically (InterviewPolicy ↔ Interview).
 */
class InterviewPolicy
{
    /** Only the owner can see their interview. */
    public function view(User $user, Interview $interview): bool
    {
        return $interview->user_id === $user->id;
    }

    /** Only the owner can start, answer or finish it. */
    public function update(User $user, Interview $interview): bool
    {
        return $interview->user_id === $user->id;
    }
}