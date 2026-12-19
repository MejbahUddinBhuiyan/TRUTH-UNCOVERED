<?php

namespace App\Policies;

use App\Models\Report;
use App\Models\User;

class ReportPolicy
{
    public function viewAny(User $user): bool
    {
        return true;
    }

    public function create(User $user): bool
    {
        return true;
    }

    /**
     * Only the owning citizen (or an authorized admin reviewer) may read a private report.
     */
    public function view(User $user, Report $report): bool
    {
        return $report->user_id === $user->id || $user->isAdmin();
    }

    /**
     * Only the owner may edit a report, and only while it remains a draft.
     */
    public function update(User $user, Report $report): bool
    {
        return $report->user_id === $user->id;
    }

    /**
     * Only the owner may delete a draft; state rules enforce draft-only deletion.
     */
    public function delete(User $user, Report $report): bool
    {
        return $report->user_id === $user->id;
    }

    /**
     * Only the owner may submit their own report.
     */
    public function submit(User $user, Report $report): bool
    {
        return $report->user_id === $user->id;
    }

    public function viewCase(User $user, Report $report): bool
    {
        return ! $user->isAdmin() && $report->user_id === $user->id && ! $report->isDraft();
    }

    public function reviewCase(User $user, Report $report): bool
    {
        return $user->isAdmin() && ! $report->isDraft();
    }

    public function updateCaseStage(User $user, Report $report): bool
    {
        return $this->reviewCase($user, $report);
    }

    /** State checks belong to the locked service so terminal retries stay idempotent. */
    public function submitFollowUp(User $user, Report $report): bool
    {
        return ! $user->isAdmin() && $report->user_id === $user->id;
    }
}
