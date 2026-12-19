<?php

namespace App\Services;

use App\Enums\ReportCategory;
use App\Enums\ReportStatus;
use App\Models\AdminAuditEvent;
use App\Models\PublicationReview;
use App\Models\Report;
use App\Models\User;
use App\Rules\BribeAmount;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class AdminPublicationService
{
    public const ACTIONS = [
        'save_draft', 'authorize', 'withdraw_authorization', 'clear_privacy',
        'approve', 'reject', 'publish', 'revoke', 'authorize_monetary', 'revoke_monetary',
    ];

    public const STATES = ['awaiting', 'approved', 'published', 'rejected', 'revoked'];

    public const ELIGIBLE_STATUSES = ['verified', 'action_taken', 'closed'];

    private const PUBLIC_FIELDS = [
        'title', 'summary', 'category', 'division', 'district', 'institution_name', 'incident_date',
    ];

    private const EVENTS = [
        'save_draft' => 'publication.draft_saved',
        'authorize' => 'publication.authorized',
        'withdraw_authorization' => 'publication.authorization_withdrawn',
        'clear_privacy' => 'publication.privacy_cleared',
        'approve' => 'publication.approved',
        'reject' => 'publication.rejected',
        'publish' => 'publication.published',
        'revoke' => 'publication.revoked',
        'authorize_monetary' => 'publication.monetary_authorized',
        'revoke_monetary' => 'publication.monetary_revoked',
    ];

    public function __construct(private readonly PublicReportPublicationService $publication) {}

    public function eligible(Report $report): bool
    {
        return in_array($report->status?->value, self::ELIGIBLE_STATUSES, true);
    }

    /**
     * Suggest only low-risk report metadata for an editable public draft.
     * The reporter's title, narrative, institution, identity and evidence are
     * deliberately NOT copied. Nothing is persisted by this helper.
     *
     * @return array<string, string|null>
     */
    public function suggestedDraft(Report $report): array
    {
        $category = $report->category;
        $label = $category?->label() ?? (app()->getLocale() === 'bn' ? 'জনস্বার্থ' : 'public-interest');
        $division = trim((string) $report->division);

        return [
            'title' => mb_substr(app()->getLocale() === 'bn' ? 'প্রতিবেদিত বিষয়: '.$label : 'Reported '.$label.' concern', 0, 200),
            'summary' => app()->getLocale() === 'bn'
                ? 'এই প্রতিবেদনটি '.$label.' বিভাগে জমা দেওয়া হয়েছে'.($division !== '' ? ' ('.$division.')' : '').'। এটি কেবল প্রকাশনার খসড়া; ব্যক্তিগত বিবরণ বা প্রমাণ এতে অন্তর্ভুক্ত নয়। প্রশাসনিক যাচাই কোনো আইনি সিদ্ধান্ত নয়।'
                : 'A report categorized as '.$label.' was submitted'.($division !== '' ? ' in '.$division : '').'. This is a proposed public summary for privacy review, not a legal finding. Private descriptions and evidence are excluded.',
            'category' => $category?->value,
            'division' => $division,
            'district' => null,
            'institution_name' => null,
            'incident_date' => $report->incident_date?->format('Y-m-d'),
        ];
    }

    /** Submitted reports enter this workspace only after internal verification. */
    public function queue(): Builder
    {
        return Report::query()
            ->where('status', '!=', ReportStatus::Draft->value)
            ->where(function (Builder $query): void {
                $query->whereIn('status', self::ELIGIBLE_STATUSES)
                    ->orWhereHas('publicationReview');
            });
    }

    public function state(Report $report): string
    {
        $summary = $report->publicSummary;
        if ($summary !== null && $summary->approval_status === 'approved'
            && $summary->visibility === 'published' && $summary->published_at !== null
            && $summary->published_at->lte(now())) {
            return 'published';
        }

        $review = $report->publicationReview;
        if ($review?->revoked_at !== null) {
            return 'revoked';
        }

        return match ($review?->approval_status) {
            'approved' => 'approved',
            'rejected' => 'rejected',
            default => 'awaiting',
        };
    }

    /** Apply the same state definitions to queue filters and dashboard counts. */
    public function filterState(Builder $query, string $state): Builder
    {
        if ($state === 'published') {
            return $query->whereHas('publicSummary', fn (Builder $summary) => $summary->publiclyVisible());
        }

        $query->whereDoesntHave('publicSummary', fn (Builder $summary) => $summary->publiclyVisible());

        return match ($state) {
            'revoked' => $query->whereHas('publicationReview', fn (Builder $review) => $review->whereNotNull('revoked_at')),
            'approved', 'rejected' => $query->whereHas('publicationReview', fn (Builder $review) => $review
                ->whereNull('revoked_at')->where('approval_status', $state)),
            default => $query->where(fn (Builder $reports) => $reports
                ->whereDoesntHave('publicationReview')
                ->orWhereHas('publicationReview', fn (Builder $review) => $review
                    ->whereNull('revoked_at')->where('approval_status', 'pending'))),
        };
    }

    /** These limits deliberately match the existing public directory table. */
    public static function publicFieldRules(): array
    {
        return [
            'title' => ['required', 'string', 'min:1', 'max:200'],
            'summary' => ['required', 'string', 'min:1', 'max:5000'],
            'category' => ['required', 'string', Rule::in(ReportCategory::values()), 'max:60'],
            'division' => ['required', 'string', 'min:1', 'max:80'],
            'district' => ['nullable', 'string', 'max:100'],
            'institution_name' => ['nullable', 'string', 'max:160'],
            'incident_date' => ['nullable', 'date_format:Y-m-d'],
        ];
    }

    /**
     * Every mutation uses the current locked report and an explicit review revision.
     * Only the publish action calls the existing service with all gates enabled.
     */
    public function handle(Report $report, User $administrator, string $action, array $data, int $expectedVersion): PublicationReview
    {
        if (! $administrator->isAdmin()) {
            throw new AuthorizationException(__('admin.publication.validation.admin_required'));
        }

        $reason = is_string($data['reason'] ?? null) ? trim($data['reason']) : ($data['reason'] ?? null);
        Validator::make(['action' => $action, 'reason' => $reason], [
            'action' => ['required', Rule::in(self::ACTIONS)],
            'reason' => ['required', 'string', 'min:10', 'max:2000'],
        ], [
            'action.*' => __('admin.publication.validation.invalid_action'),
            'reason.*' => __('admin.publication.validation.reason'),
        ])->validate();

        if (in_array($action, ['publish', 'revoke', 'authorize_monetary', 'revoke_monetary'], true)) {
            Validator::make($data, ['confirmation' => ['required', 'accepted']], [
                'confirmation.*' => __('admin.publication.validation.confirmation'),
            ])->validate();
        }

        return DB::transaction(function () use ($report, $administrator, $action, $data, $expectedVersion, $reason): PublicationReview {
            // Locking the parent also serializes creation of the one-to-one review.
            $current = Report::query()->whereKey($report->getKey())->lockForUpdate()->firstOrFail();
            abort_if($current->isDraft(), 404);
            $canOnlyHide = in_array($action, ['revoke', 'withdraw_authorization', 'revoke_monetary'], true)
                && $current->publicationReview()->exists();
            if (! $this->eligible($current) && ! $canOnlyHide) {
                $this->fail('action', 'ineligible');
            }

            Validator::make(['reference' => $current->reference], [
                'reference' => ['required', 'string', 'max:40', 'regex:/^[A-Za-z0-9-]+$/'],
            ], ['reference.*' => __('admin.publication.validation.reference')])->validate();

            $review = PublicationReview::query()->where('report_id', $current->id)->lockForUpdate()->first();
            $review ??= new PublicationReview;
            if ($expectedVersion < 0 || $review->version !== $expectedVersion) {
                $this->fail('version', 'stale');
            }

            $current->load('publicSummary');
            $wasPublished = $current->publicSummary !== null
                && $current->publicSummary->visibility === 'published'
                && $current->publicSummary->published_at !== null;
            $previous = $this->snapshot($review, $wasPublished);
            $review->forceFill(['report_id' => $current->id]);

            switch ($action) {
                case 'save_draft':
                    $fields = $this->validatePublicFields($data);
                    // An identical save is a no-op: retain approval, privacy
                    // clearance, publication visibility and the review version.
                    if ($review->exists && $this->samePublicFields($review, $fields)) {
                        return $review->refresh();
                    }
                    $review->forceFill($fields);
                    $review->forceFill([
                        'approval_status' => 'pending', 'reviewed_by' => null, 'reviewed_at' => null,
                        'privacy_cleared' => false, 'privacy_cleared_by' => null,
                        'privacy_cleared_at' => null, 'revoked_at' => null,
                    ]);
                    break;

                case 'authorize':
                    $basis = is_string($data['authorization_basis'] ?? null) ? trim($data['authorization_basis']) : ($data['authorization_basis'] ?? null);
                    Validator::make(['authorization_basis' => $basis], [
                        'authorization_basis' => ['required', 'string', 'min:10', 'max:2000'],
                    ], ['authorization_basis.*' => __('admin.publication.validation.authorization')])->validate();
                    // Re-confirming the same recorded basis must not erase approvals.
                    if ($review->exists && $review->publication_requested
                        && $review->authorized_at !== null && trim((string) $review->authorization_basis) === $basis) {
                        return $review->refresh();
                    }
                    $review->forceFill([
                        'publication_requested' => true, 'authorization_basis' => $basis,
                        'authorized_by' => $administrator->id, 'authorized_at' => now(),
                        'approval_status' => 'pending', 'reviewed_by' => null, 'reviewed_at' => null,
                        'privacy_cleared' => false, 'privacy_cleared_by' => null,
                        'privacy_cleared_at' => null, 'revoked_at' => null,
                    ]);
                    break;

                case 'withdraw_authorization':
                    if (! $review->publication_requested) {
                        $this->fail('action', 'authorization_required');
                    }
                    $review->forceFill([
                        'publication_requested' => false, 'authorization_basis' => null,
                        'authorized_by' => null, 'authorized_at' => null,
                        'approval_status' => 'pending', 'reviewed_by' => null, 'reviewed_at' => null,
                        'privacy_cleared' => false, 'privacy_cleared_by' => null,
                        'privacy_cleared_at' => null, 'revoked_at' => now(),
                    ]);
                    break;

                case 'clear_privacy':
                    $this->requireSummary($review);
                    $this->requireAuthorization($review);
                    $review->forceFill([
                        'privacy_cleared' => true, 'privacy_cleared_by' => $administrator->id,
                        'privacy_cleared_at' => now(),
                    ]);
                    break;

                case 'approve':
                    $this->requireSummary($review);
                    $this->requireAuthorization($review);
                    $this->requirePrivacy($review);
                    $review->forceFill([
                        'approval_status' => 'approved', 'reviewed_by' => $administrator->id,
                        'reviewed_at' => now(), 'revoked_at' => null,
                    ]);
                    break;

                case 'reject':
                    $review->forceFill([
                        'approval_status' => 'rejected', 'reviewed_by' => $administrator->id,
                        'reviewed_at' => now(), 'privacy_cleared' => false,
                        'privacy_cleared_by' => null, 'privacy_cleared_at' => null, 'revoked_at' => null,
                    ]);
                    break;

                case 'publish':
                    $this->requireSummary($review);
                    $this->requireAuthorization($review);
                    $this->requirePrivacy($review);
                    if ($review->approval_status !== 'approved' || $review->reviewed_at === null || $review->revoked_at !== null) {
                        $this->fail('action', 'approval_required');
                    }
                    break;

                case 'revoke':
                    if (! $wasPublished) {
                        $this->fail('action', 'invalid_action');
                    }
                    $review->forceFill([
                        'revoked_at' => now(), 'approval_status' => 'pending',
                        'reviewed_by' => null, 'reviewed_at' => null,
                        'privacy_cleared' => false, 'privacy_cleared_by' => null, 'privacy_cleared_at' => null,
                    ]);
                    break;

                case 'authorize_monetary':
                    $this->requireSummary($review);
                    foreach (['authorized', 'privacy_cleared', 'reviewed'] as $provenance) {
                        $recordedAt = $review->getAttribute($provenance.'_at');
                        if ($review->getAttribute($provenance.'_by') === null
                            || $recordedAt === null || $recordedAt->isFuture()) {
                            $this->fail('action', 'monetary_publication_required');
                        }
                    }
                    $this->requireAuthorization($review);
                    $this->requirePrivacy($review);
                    if ($review->approval_status !== 'approved' || $review->reviewed_at === null || $review->revoked_at !== null
                        || ! $current->publicSummary()->publiclyVisible()->exists()) {
                        $this->fail('action', 'monetary_publication_required');
                    }
                    if ($current->publicSummary->category !== $current->category?->value
                        || $review->category !== $current->publicSummary->category) {
                        $this->fail('action', 'monetary_category');
                    }
                    $basis = is_string($data['monetary_authorization_basis'] ?? null)
                        ? trim($data['monetary_authorization_basis']) : ($data['monetary_authorization_basis'] ?? null);
                    Validator::make(['monetary_authorization_basis' => $basis], [
                        'monetary_authorization_basis' => ['required', 'string', 'min:10', 'max:2000'],
                    ], ['monetary_authorization_basis.*' => __('admin.publication.validation.monetary_authorization')])->validate();

                    $amount = $current->getRawOriginal('bribe_amount');
                    // SQLite PDO represents DECIMAL values as floats. Inspect its
                    // decimal text before any Eloquent cast could round bad input.
                    $amount = is_float($amount) ? (string) $amount : $amount;
                    Validator::make(['bribe_amount' => $amount], [
                        'bribe_amount' => ['required', new BribeAmount($current->category?->value)],
                    ])->validate();
                    [$whole, $fraction] = array_pad(explode('.', (string) $amount, 2), 2, '');
                    $review->forceFill([
                        'aggregate_bribe_amount' => $whole.'.'.str_pad($fraction, 2, '0'),
                        'monetary_authorization_basis' => $basis,
                        'monetary_authorized_by' => $administrator->id,
                        'monetary_authorized_at' => now(),
                    ]);
                    break;

                case 'revoke_monetary':
                    if (! $review->exists) {
                        $this->fail('action', 'invalid_action');
                    }
                    $this->clearMonetaryAuthorization($review);
                    break;
            }

            if (in_array($action, ['save_draft', 'authorize', 'withdraw_authorization', 'reject', 'revoke'], true)) {
                $this->clearMonetaryAuthorization($review);
            }
            $review->forceFill(['version' => $review->version + 1])->save();

            if ($action === 'publish') {
                $this->publication->sync([
                    'reference' => $current->reference,
                    'approval_status' => $review->approval_status,
                    'publication_requested' => (bool) $review->publication_requested,
                    'privacy_cleared' => (bool) $review->privacy_cleared,
                    ...$this->publicFields($review),
                ]);
            } elseif (in_array($action, ['save_draft', 'authorize', 'withdraw_authorization', 'reject', 'revoke'], true)) {
                // These operations always fail at least one gate and can only hide.
                $this->publication->sync([
                    'reference' => $current->reference,
                    'approval_status' => $review->approval_status,
                    'publication_requested' => (bool) $review->publication_requested,
                    'privacy_cleared' => (bool) $review->privacy_cleared,
                ]);
            }

            $isPublished = $action === 'publish' || ($wasPublished && ! in_array($action, ['save_draft', 'authorize', 'withdraw_authorization', 'reject', 'revoke'], true));
            $next = $this->snapshot($review, $isPublished);
            $this->record($current, $administrator, self::EVENTS[$action], $previous, $next, $reason);
            if ($wasPublished && ! $isPublished && $action !== 'revoke') {
                $this->record($current, $administrator, 'publication.hidden', $previous, $next, $reason);
            }

            return $review->refresh();
        }, 3);
    }

    private function requireSummary(PublicationReview $review): void
    {
        try {
            $this->validatePublicFields($this->publicFields($review));
        } catch (ValidationException) {
            $this->fail('action', 'summary_required');
        }
    }

    private function clearMonetaryAuthorization(PublicationReview $review): void
    {
        $review->forceFill([
            'aggregate_bribe_amount' => null, 'monetary_authorization_basis' => null,
            'monetary_authorized_by' => null, 'monetary_authorized_at' => null,
        ]);
    }

    private function requireAuthorization(PublicationReview $review): void
    {
        if (! $review->publication_requested || $review->authorized_at === null
            || mb_strlen(trim($review->authorization_basis ?? '')) < 10) {
            $this->fail('action', 'authorization_required');
        }
    }

    private function requirePrivacy(PublicationReview $review): void
    {
        if (! $review->privacy_cleared || $review->privacy_cleared_at === null) {
            $this->fail('action', 'privacy_required');
        }
    }

    private function publicFields(PublicationReview $review): array
    {
        return [
            ...Arr::only($review->getAttributes(), self::PUBLIC_FIELDS),
            'incident_date' => $review->incident_date?->format('Y-m-d'),
        ];
    }

    /**
     * Compare the same validated, public-only fields used by the directory.
     * Null and empty optional text fields represent the same blank value.
     *
     * @param  array<string, mixed>  $submitted
     */
    private function samePublicFields(PublicationReview $review, array $submitted): bool
    {
        $saved = $this->publicFields($review);
        foreach (self::PUBLIC_FIELDS as $field) {
            if (trim((string) ($saved[$field] ?? '')) !== trim((string) ($submitted[$field] ?? ''))) {
                return false;
            }
        }

        return true;
    }

    private function validatePublicFields(array $data): array
    {
        $fields = Arr::only($data, self::PUBLIC_FIELDS);
        foreach ($fields as $key => $value) {
            if (is_string($value)) {
                $fields[$key] = trim($value);
            }
        }

        $messages = [];
        foreach (self::PUBLIC_FIELDS as $field) {
            $messages[$field.'.*'] = __('admin.publication.validation.invalid_field');
            $messages[$field.'.required'] = __('admin.publication.validation.summary_required');
        }

        return Validator::make($fields, self::publicFieldRules(), $messages)->validate();
    }

    private function snapshot(PublicationReview $review, bool $published): array
    {
        return [
            'approval_status' => $review->approval_status,
            'publication_requested' => (bool) $review->publication_requested,
            'privacy_cleared' => (bool) $review->privacy_cleared,
            'monetary_authorized' => $review->monetary_authorized_at !== null,
            'revoked' => $review->revoked_at !== null,
            'visibility' => $published ? 'published' : 'hidden',
            'version' => $review->version,
        ];
    }

    private function record(Report $report, User $administrator, string $action, array $previous, array $next, string $reason): void
    {
        AdminAuditEvent::create([
            'actor_id' => $administrator->id, 'report_id' => $report->id,
            'action' => $action, 'subject_type' => 'report', 'subject_id' => $report->uuid,
            'subject_reference' => $report->reference,
            'previous_state' => $previous, 'new_state' => $next,
            'reason' => $reason, 'created_at' => now(),
        ]);
    }

    private function fail(string $field, string $key): never
    {
        throw ValidationException::withMessages([$field => __('admin.publication.validation.'.$key)]);
    }
}
