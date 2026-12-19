<?php

namespace App\Policies;

use App\Models\LeaderboardPreference;
use App\Models\User;

class LeaderboardPreferencePolicy
{
    public function updateOwn(User $user, ?LeaderboardPreference $preference = null): bool
    {
        if ($user->isAdmin()) {
            return false;
        }

        return $preference === null || (int) $preference->user_id === (int) $user->getKey();
    }
}
