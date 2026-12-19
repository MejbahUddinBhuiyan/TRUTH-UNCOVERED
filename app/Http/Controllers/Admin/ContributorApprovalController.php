<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\LegalAwareness\ApproveContributorRequest;
use App\Http\Requests\LegalAwareness\ContributorFilterRequest;
use App\Http\Requests\LegalAwareness\RevokeContributorRequest;
use App\Models\ContributorApproval;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class ContributorApprovalController extends Controller
{
    public function index(ContributorFilterRequest $request): View
    {
        $filters = $request->filters();

        $query = User::query()->where('is_admin', false)->with('activeContributorApproval');
        $search = trim((string) ($filters['search'] ?? ''));
        if ($search !== '') {
            $pattern = '%'.$search.'%';
            $query->where(fn ($builder) => $builder->where('name', 'like', $pattern)
                ->orWhere('email', 'like', $pattern));
        }
        if (($filters['state'] ?? null) === 'approved') {
            $query->whereHas('contributorApprovals', fn ($approvals) => $approvals->whereNull('revoked_at'));
        } elseif (($filters['state'] ?? null) === 'not_approved') {
            $query->whereDoesntHave('contributorApprovals', fn ($approvals) => $approvals->whereNull('revoked_at'));
        }

        return view('admin.legal-awareness.contributors', [
            'contributors' => $query->orderBy('name')->paginate(20)->withQueryString(),
            'filters' => $filters,
            'counts' => [
                'approved' => ContributorApproval::query()->whereNull('revoked_at')->distinct('user_id')->count('user_id'),
                'not_approved' => User::query()->where('is_admin', false)
                    ->whereDoesntHave('contributorApprovals', fn ($approvals) => $approvals->whereNull('revoked_at'))
                    ->count(),
            ],
        ]);
    }

    public function approve(ApproveContributorRequest $request, User $user): RedirectResponse
    {
        abort_if($user->isAdmin(), 404);
        $data = $request->validated();

        DB::transaction(function () use ($request, $user, $data): void {
            $lockedUser = User::query()->lockForUpdate()->findOrFail($user->getKey());
            if ($lockedUser->isAdmin()) {
                abort(404);
            }

            if (! $lockedUser->contributorApprovals()->whereNull('revoked_at')->exists()) {
                ContributorApproval::query()->create([
                    'user_id' => $lockedUser->getKey(),
                    'approved_by' => $request->user()->getKey(),
                    'approved_at' => now(),
                    'approval_reason' => $data['reason'] ?? null,
                ]);
            }
        });

        return back()->with('success', __('legal.admin.contributors.approved_message'));
    }

    public function revoke(RevokeContributorRequest $request, User $user): RedirectResponse
    {
        abort_if($user->isAdmin(), 404);
        $data = $request->validated();

        DB::transaction(function () use ($request, $user, $data): void {
            $lockedUser = User::query()->lockForUpdate()->findOrFail($user->getKey());
            if ($lockedUser->isAdmin()) {
                abort(404);
            }
            $approval = $lockedUser->contributorApprovals()
                ->whereNull('revoked_at')
                ->latest('approved_at')
                ->lockForUpdate()
                ->first();

            if (! $approval) {
                throw ValidationException::withMessages([
                    'contributor' => __('legal.admin.contributors.not_approved_message'),
                ]);
            }

            $approval->forceFill([
                'revoked_by' => $request->user()->getKey(),
                'revoked_at' => now(),
                'revocation_reason' => $data['reason'],
            ])->save();
        });

        return back()->with('success', __('legal.admin.contributors.revoked_message'));
    }
}
