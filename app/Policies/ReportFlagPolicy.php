<?php

namespace App\Policies;

use App\Models\ReportFlag;
use App\Models\User;

class ReportFlagPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->isAdmin();
    }

    public function view(User $user, ReportFlag $flag): bool
    {
        return $user->isAdmin() || $flag->flagged_by_user_id === $user->id;
    }

    public function create(User $user): bool
    {
        return true;
    }
}
