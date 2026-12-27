<?php

namespace App\Policies;

use App\Models\JobFitAnalysis;
use App\Models\User;

/** A Job-Fit analysis belongs to its owner only. */
class JobFitAnalysisPolicy
{
    public function view(User $user, JobFitAnalysis $analysis): bool
    {
        return $analysis->user_id === $user->id;
    }

    public function delete(User $user, JobFitAnalysis $analysis): bool
    {
        return $analysis->user_id === $user->id;
    }
}
