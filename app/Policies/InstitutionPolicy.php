<?php

namespace App\Policies;

use App\Models\Institution;
use App\Models\User;

/**
 * Anyone may read public trust information (handled without a user).
 * Only Trust Score administrators may change anything.
 */
class InstitutionPolicy
{
    public function create(User $user): bool
    {
        return $user->isAdmin();
    }

    public function update(User $user, Institution $institution): bool
    {
        return $user->isAdmin();
    }

    public function recalculate(User $user, Institution $institution): bool
    {
        return $user->isAdmin();
    }

    public function viewAuditLogs(User $user, Institution $institution): bool
    {
        return $user->isAdmin();
    }
}
