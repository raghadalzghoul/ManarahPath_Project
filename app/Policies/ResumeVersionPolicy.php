<?php

namespace App\Policies;

use App\Models\ResumeVersion;
use App\Models\User;

/** A CV version (improved, built, tailored) belongs to its owner only. */
class ResumeVersionPolicy
{
    public function view(User $user, ResumeVersion $version): bool
    {
        return $version->user_id === $user->id;
    }

    public function update(User $user, ResumeVersion $version): bool
    {
        return $version->user_id === $user->id;
    }

    public function delete(User $user, ResumeVersion $version): bool
    {
        return $version->user_id === $user->id;
    }
}
