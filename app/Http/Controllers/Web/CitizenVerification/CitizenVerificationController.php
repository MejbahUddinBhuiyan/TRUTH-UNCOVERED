<?php

namespace App\Http\Controllers\Web\CitizenVerification;

use App\Http\Controllers\Controller;
use App\Http\Requests\CitizenVerification\StoreCitizenVerificationRequest;
use App\Models\CitizenVerificationRequest;
use App\Services\CitizenVerification\VerificationRequestService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

/**
 * Citizen pages for the Verified Citizen badge (Member-3).
 * Requesting a badge is optional and never needed to submit a report.
 */
class CitizenVerificationController extends Controller
{
    public function __construct(private readonly VerificationRequestService $service) {}

    public function index(Request $request): View
    {
        $user = $request->user();

        $requests = CitizenVerificationRequest::query()
            ->where('user_id', $user->id)
            ->with(['events' => fn ($query) => $query->limit(10)])
            ->latest('id')
            ->get();

        $current = $requests->first();

        return view('citizen.verification.index', [
            'user' => $user,
            'current' => $current,
            'history' => $requests->skip(1),
            'canRequest' => ! $user->isAdmin() && ! $user->isVerifiedCitizen() && ! ($current?->isActive() ?? false),
        ]);
    }

    public function create(Request $request): View|RedirectResponse
    {
        $user = $request->user();

        $active = CitizenVerificationRequest::query()
            ->where('user_id', $user->id)
            ->whereIn('status', ['pending', 'under_review'])
            ->exists();

        if ($user->isAdmin() || $user->isVerifiedCitizen() || $active) {
            return redirect()->route('citizen.verification.index')
                ->with('status', __('verification.flash.no_new_request_needed'));
        }

        return view('citizen.verification.create', [
            'accept' => $this->service->inspector()->acceptAttribute(),
            'maxMb' => $this->service->inspector()->maxMegabytes(),
            'retention' => config('citizen_verification.retention_days'),
        ]);
    }

    public function store(StoreCitizenVerificationRequest $request): RedirectResponse
    {
        $this->service->submit($request->user(), $request->file('nid_image'));

        return redirect()->route('citizen.verification.index')
            ->with('status', __('verification.flash.submitted'));
    }

    public function cancel(Request $request, CitizenVerificationRequest $verification): RedirectResponse
    {
        Gate::authorize('cancel', $verification);

        $this->service->cancel($verification, $request->user());

        return redirect()->route('citizen.verification.index')
            ->with('status', __('verification.flash.cancelled'));
    }
}
