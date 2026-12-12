<?php

namespace App\Policies;

use App\Models\ModerationCase;
use App\Models\User;

class ModerationCasePolicy
{
    public function viewAny(User $user): bool
    {
        return $user->isAdmin();
    }

    public function view(User $user, ModerationCase $moderationCase): bool
    {
        return $user->isAdmin();
    }

    public function decide(User $user, ModerationCase $moderationCase): bool
    {
        return $user->isAdmin();
    }
}
