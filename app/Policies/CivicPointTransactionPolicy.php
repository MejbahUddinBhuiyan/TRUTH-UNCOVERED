<?php

namespace App\Policies;

use App\Models\CivicPointTransaction;
use App\Models\User;

class CivicPointTransactionPolicy
{
    public function viewOwn(User $user): bool
    {
        return ! $user->isAdmin();
    }

    public function viewTransaction(User $user, CivicPointTransaction $transaction): bool
    {
        return $user->isAdmin() || (int) $transaction->user_id === (int) $user->getKey();
    }

    public function manageRewards(User $user): bool
    {
        return $user->isAdmin();
    }
}
