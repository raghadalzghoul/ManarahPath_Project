<?php

namespace App\Policies;

use App\Models\JobApplication;
use App\Models\User;

/** An application belongs to its owner only. */
class JobApplicationPolicy
{
    public function update(User $user, JobApplication $application): bool
    {
        return $application->user_id === $user->id;
    }

    public function delete(User $user, JobApplication $application): bool
    {
        return $application->user_id === $user->id;
    }
}
