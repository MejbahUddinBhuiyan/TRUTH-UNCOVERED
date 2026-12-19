<?php

namespace App\Http\Controllers\Admin;

use App\Enums\CitizenVerificationStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\CitizenVerification\Admin\ApproveCitizenVerificationRequest;
use App\Http\Requests\CitizenVerification\Admin\RejectCitizenVerificationRequest;
use App\Http\Requests\CitizenVerification\Admin\RevokeCitizenVerificationRequest;
use App\Http\Requests\CitizenVerification\Admin\StartCitizenVerificationReviewRequest;
use App\Models\CitizenVerificationEvent;
use App\Models\CitizenVerificationRequest;
use App\Models\User;
use App\Services\CitizenVerification\NidDocumentStorageService;
use App\Services\CitizenVerification\VerificationReviewService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Admin Panel section "Citizen Verification" (Member-3).
 *
 * Separate from report verification, evidence review and publication:
 * approving a citizen never approves their reports.
 */
class CitizenVerificationReviewController extends Controller
{
    public function __construct(
        private readonly VerificationReviewService $review,
        private readonly NidDocumentStorageService $storage,
    ) {}

    public function index(Request $request): View
    {
        $filters = $request->validate([
            'search' => ['nullable', 'string', 'max:100'],
            'status' => ['nullable', 'string', Rule::in(CitizenVerificationStatus::values())],
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:from'],
            'sort' => ['nullable', 'string', Rule::in(['newest', 'oldest'])],
        ]);

        $query = CitizenVerificationRequest::query()
            ->with(['user:id,name,email', 'document', 'reviewStarter:id,name']);

        if ($search = trim((string) ($filters['search'] ?? ''))) {
            $pattern = '%'.$search.'%';
            $query->where(fn (Builder $q) => $q
                ->where('public_reference', 'like', $pattern)
                ->orWhereHas('user', fn (Builder $u) => $u->where('name', 'like', $pattern)->orWhere('email', 'like', $pattern)));
        }

        if (! empty($filters['status'])) {
            $query->where('status', $filters['status']);
        }

        if (! empty($filters['from'])) {
            $query->whereDate('submitted_at', '>=', $filters['from']);
        }

        if (! empty($filters['to'])) {
            $query->whereDate('submitted_at', '<=', $filters['to']);
        }

        ($filters['sort'] ?? 'oldest') === 'newest'
            ? $query->orderByDesc('submitted_at')->orderByDesc('id')
            : $query->orderBy('submitted_at')->orderBy('id');

        $counts = CitizenVerificationRequest::query()
            ->selectRaw('status, COUNT(*) as aggregate')
            ->groupBy('status')
            ->pluck('aggregate', 'status');

        return view('admin.citizen-verification.index', [
            'requests' => $query->paginate((int) config('citizen_verification.per_page', 15))->withQueryString(),
            'filters' => $filters,
            'statuses' => CitizenVerificationStatus::cases(),
            'stats' => [
                'total' => (int) $counts->sum(),
                'pending' => (int) ($counts['pending'] ?? 0),
                'under_review' => (int) ($counts['under_review'] ?? 0),
                'approved_citizens' => User::query()->whereNotNull('citizen_verified_at')->count(),
                'rejected' => (int) ($counts['rejected'] ?? 0),
                'revoked' => (int) ($counts['revoked'] ?? 0),
            ],
            'recent' => CitizenVerificationEvent::query()
                ->with(['verificationRequest:id,uuid,public_reference', 'actor:id,name'])
                ->latest('created_at')->latest('id')->limit(6)->get(),
        ]);
    }

    public function show(Request $request, CitizenVerificationRequest $verification): View
    {
        Gate::authorize('review', $verification);

        $verification->load(['user', 'document', 'events.actor', 'reviewer:id,name', 'revoker:id,name']);

        return view('admin.citizen-verification.show', [
            'item' => $verification,
            'citizen' => $verification->user,
            'previous' => CitizenVerificationRequest::query()
                ->where('user_id', $verification->user_id)
                ->whereKeyNot($verification->id)
                ->latest('id')->limit(5)->get(),
            'documentAvailable' => $verification->document !== null && $this->storage->exists($verification->document->storage_key),
            'checklist' => ApproveCitizenVerificationRequest::CHECKLIST,
            'reasons' => VerificationReviewService::REJECTION_REASONS,
        ]);
    }

    /**
     * Streams the decrypted NID image to an authorized administrator only.
     * Authorization and an audit entry happen on EVERY request.
     */
    public function document(Request $request, CitizenVerificationRequest $verification): Response
    {
        Gate::authorize('viewDocument', $verification);

        $document = $verification->document;

        abort_if($document === null, 410, __('verification.errors.document_missing'));

        $bytes = $this->storage->read($document);
        $this->review->recordDocumentView($verification, $request->user());

        return response($bytes, 200, [
            'Content-Type' => $document->mime_type,
            'Content-Length' => (string) strlen($bytes),
            'Content-Disposition' => 'inline; filename="identity-review-'.substr($verification->uuid, 0, 8).'"',
            'Cache-Control' => 'no-store, no-cache, must-revalidate, private, max-age=0',
            'Pragma' => 'no-cache',
            'Expires' => '0',
            'X-Content-Type-Options' => 'nosniff',
            'Content-Security-Policy' => "default-src 'none'; sandbox",
            'Cross-Origin-Resource-Policy' => 'same-origin',
            'Referrer-Policy' => 'no-referrer',
            'X-Robots-Tag' => 'noindex, nofollow',
        ]);
    }

    public function startReview(StartCitizenVerificationReviewRequest $request, CitizenVerificationRequest $verification): RedirectResponse
    {
        Gate::authorize('review', $verification);
        $this->review->startReview($verification, $request->user(), (int) $request->validated('version'));

        return $this->back($verification, 'review_started');
    }

    public function approve(ApproveCitizenVerificationRequest $request, CitizenVerificationRequest $verification): RedirectResponse
    {
        Gate::authorize('review', $verification);
        $this->review->approve($verification, $request->user(), (int) $request->validated('version'), $request->validated('note'));

        return $this->back($verification, 'approved');
    }

    public function reject(RejectCitizenVerificationRequest $request, CitizenVerificationRequest $verification): RedirectResponse
    {
        Gate::authorize('review', $verification);
        $this->review->reject(
            $verification,
            $request->user(),
            (int) $request->validated('version'),
            $request->validated('reason'),
            $request->validated('citizen_feedback'),
            $request->validated('internal_note'),
        );

        return $this->back($verification, 'rejected');
    }

    public function revoke(RevokeCitizenVerificationRequest $request, CitizenVerificationRequest $verification): RedirectResponse
    {
        Gate::authorize('review', $verification);
        $this->review->revoke($verification, $request->user(), (int) $request->validated('version'), $request->validated('reason'));

        return $this->back($verification, 'revoked');
    }

    private function back(CitizenVerificationRequest $verification, string $flash): RedirectResponse
    {
        return redirect()->route('admin.citizen-verification.show', $verification)
            ->with('status', __('verification.admin.flash.'.$flash));
    }
}
