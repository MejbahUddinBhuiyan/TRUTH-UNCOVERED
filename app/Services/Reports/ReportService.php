<?php

namespace App\Services\Reports;

use App\Enums\CaseStage;
use App\Enums\IdentityDisplayMode;
use App\Enums\ReportCategory;
use App\Enums\ReportStatus;
use App\Exceptions\ReportStateException;
use App\Models\Institution;
use App\Models\Report;
use App\Models\ReportStatusHistory;
use App\Models\User;
use App\Rules\BribeAmount;
use App\Services\Moderation\RepeatOffenderService;
use App\Support\Bangladesh;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

class ReportService
{
    /**
     * Fields a citizen is permitted to supply on draft/report forms.
     * Privileged fields (`status`, `reference`, `submitted_at`, `user_id`)
     * are strictly excluded.
     *
     * @var list<string>
     */
    private const ALLOWED_FIELDS = [
        'institution_id',
        'institution_name',
        'title',
        'category',
        'bribe_amount',
        'description',
        'incident_date',
        'incident_time',
        'division',
        'district',
        'upazila_or_location',
        'latitude',
        'longitude',
        'identity_preference',
        'client_draft_uuid',
    ];

    public function __construct(
        private readonly ReportReferenceGenerator $referenceGenerator,
        private readonly ?RepeatOffenderService $offenderService = null
    ) {}

    /**
     * Create a new private draft (idempotent when `client_draft_uuid` is provided).
     *
     * @param  array<string, mixed>  $attributes
     */
    public function createDraft(User $user, array $attributes): Report
    {
        $payload = $this->prepareAttributes($attributes);

        return DB::transaction(function () use ($user, $payload): Report {
            if (! empty($payload['client_draft_uuid'])) {
                $existing = Report::query()
                    ->where('client_draft_uuid', $payload['client_draft_uuid'])
                    ->lockForUpdate()
                    ->first();

                if ($existing !== null) {
                    if ($existing->user_id !== $user->id) {
                        throw new ReportStateException(
                            __('report_making.errors.draft_uuid_conflict'),
                            409
                        );
                    }

                    if (! $existing->isDraft()) {
                        throw new ReportStateException(
                            __('report_making.errors.already_submitted'),
                            409
                        );
                    }

                    $existing->fill(Arr::except($payload, ['client_draft_uuid']));
                    $existing->save();

                    return $existing->fresh(['institution', 'statusHistories']);
                }
            }

            $report = new Report($payload);
            $report->user_id = $user->id;
            $report->status = ReportStatus::Draft;
            $report->identity_preference = $payload['identity_preference']
                ?? IdentityDisplayMode::Anonymous->value;
            $report->save();

            $this->recordHistory(
                report: $report,
                actor: $user,
                from: null,
                to: ReportStatus::Draft,
                note: __('report_making.history.draft_created')
            );

            return $report->fresh(['institution', 'statusHistories']);
        }, 3);
    }

    /**
     * Update an existing draft belonging to the citizen.
     *
     * @param  array<string, mixed>  $attributes
     */
    public function updateDraft(Report $report, User $user, array $attributes): Report
    {
        return DB::transaction(function () use ($report, $user, $attributes): Report {
            $locked = Report::query()
                ->whereKey($report->id)
                ->lockForUpdate()
                ->firstOrFail();

            if (! $locked->isEditable()) {
                throw new ReportStateException(
                    __('report_making.errors.cannot_edit_submitted'),
                    409
                );
            }

            $locked->fill($this->prepareAttributes($attributes, $locked));
            $locked->save();

            $this->recordHistory(
                report: $locked,
                actor: $user,
                from: ReportStatus::Draft,
                to: ReportStatus::Draft,
                note: __('report_making.history.draft_updated')
            );

            return $locked->fresh(['institution', 'statusHistories']);
        }, 3);
    }

    /**
     * Finalize and submit an existing draft.
     */
    public function submitReport(Report $report, User $user): Report
    {
        $restriction = ($this->offenderService ?? app(RepeatOffenderService::class))
            ->activeReportingRestriction($user);

        if ($restriction !== null) {
            throw new ReportStateException(
                __('moderation.errors.reporting_restricted', [
                    'until' => $restriction->expires_at?->format('d M Y, H:i') ?? '—',
                ]),
                403
            );
        }

        return DB::transaction(function () use ($report, $user): Report {
            $locked = Report::query()
                ->whereKey($report->id)
                ->lockForUpdate()
                ->firstOrFail();

            if (! $locked->isDraft()) {
                throw new ReportStateException(
                    __('report_making.errors.already_submitted'),
                    409
                );
            }

            $this->validateReadyForSubmission($locked);

            $locked->reference = $this->referenceGenerator->nextForYear(now());
            $locked->status = ReportStatus::Submitted;
            $locked->case_stage = CaseStage::Received;
            $locked->case_stage_version = 0;
            $locked->submitted_at = now();
            $locked->save();

            $this->recordHistory(
                report: $locked,
                actor: $user,
                from: ReportStatus::Draft,
                to: ReportStatus::Submitted,
                note: __('report_making.history.submitted')
            );

            return $locked->fresh(['institution', 'statusHistories']);
        }, 3);
    }

    /**
     * Create and immediately submit a report in one atomic transaction.
     *
     * @param  array<string, mixed>  $attributes
     */
    public function createAndSubmit(User $user, array $attributes): Report
    {
        return DB::transaction(function () use ($user, $attributes): Report {
            $draft = $this->createDraft($user, $attributes);

            return $this->submitReport($draft, $user);
        }, 3);
    }

    /**
     * Delete an unsubmitted draft. Submitted reports cannot be deleted.
     */
    public function deleteDraft(Report $report): void
    {
        DB::transaction(function () use ($report): void {
            $locked = Report::query()
                ->whereKey($report->id)
                ->lockForUpdate()
                ->firstOrFail();

            if (! $locked->isDeletable()) {
                throw new ReportStateException(
                    __('report_making.errors.cannot_delete_submitted'),
                    409
                );
            }

            $locked->delete();
        }, 3);
    }

    /**
     * Validation rules required to transition a report from draft to submitted.
     *
     * @return array<string, mixed>
     */
    public static function submissionRules(?string $category = null): array
    {
        return [
            'title' => ['required', 'string', 'min:5', 'max:200'],
            'category' => ['required', 'string', Rule::in(ReportCategory::values())],
            'bribe_amount' => ['nullable', new BribeAmount($category)],
            'description' => ['required', 'string', 'min:20', 'max:10000'],
            'incident_date' => ['required', 'date_format:Y-m-d', 'before_or_equal:today'],
            'incident_time' => ['nullable', 'date_format:H:i'],
            'division' => ['required', 'string', Rule::in(Bangladesh::divisions())],
            'district' => ['required', 'string', 'max:100'],
            'upazila_or_location' => ['nullable', 'string', 'max:255'],
            'institution_id' => ['nullable', 'integer', 'exists:institutions,id'],
            'institution_name' => ['nullable', 'string', 'max:160'],
            'identity_preference' => ['required', 'string', Rule::in(IdentityDisplayMode::values())],
        ];
    }

    private function validateReadyForSubmission(Report $report): void
    {
        $data = [
            'title' => $report->title,
            'category' => $report->category?->value,
            'bribe_amount' => $report->bribe_amount,
            'description' => $report->description,
            'incident_date' => $report->incident_date?->format('Y-m-d'),
            'incident_time' => $report->incident_time,
            'division' => $report->division,
            'district' => $report->district,
            'upazila_or_location' => $report->upazila_or_location,
            'institution_id' => $report->institution_id,
            'institution_name' => $report->institution_name,
            'identity_preference' => $report->identity_preference?->value,
        ];

        $validator = Validator::make($data, self::submissionRules($data['category']));

        $validator->after(function ($validator) use ($data, $report): void {
            // Verified Citizen attribution (Member-3): only while the owner
            // holds a current badge. Never trusted from the client.
            if (
                $data['identity_preference'] === IdentityDisplayMode::VerifiedCitizen->value
                && ! ($report->user?->isVerifiedCitizen() ?? false)
            ) {
                $validator->errors()->add(
                    'identity_preference',
                    __('verification.errors.verified_mode_requires_badge')
                );
            }

            if (
                ! empty($data['division'])
                && ! empty($data['district'])
                && ! Bangladesh::districtBelongsTo($data['district'], $data['division'])
            ) {
                $validator->errors()->add(
                    'district',
                    __('report_making.validation.district_division_mismatch')
                );
            }
        });

        $validator->validate();
    }

    /**
     * @param  array<string, mixed>  $attributes
     * @return array<string, mixed>
     */
    private function prepareAttributes(array $attributes, ?Report $report = null): array
    {
        $filtered = Arr::only($attributes, self::ALLOWED_FIELDS);

        foreach ([
            'title',
            'description',
            'upazila_or_location',
            'institution_name',
            'incident_time',
            'bribe_amount',
        ] as $textField) {
            if (array_key_exists($textField, $filtered) && is_string($filtered[$textField])) {
                $trimmed = trim($filtered[$textField]);
                $filtered[$textField] = $trimmed === '' ? null : $trimmed;
            }
        }

        $category = array_key_exists('category', $filtered)
            ? $filtered['category'] : $report?->category?->value;

        if (array_key_exists('bribe_amount', $filtered)) {
            Validator::make($filtered, [
                'bribe_amount' => ['nullable', new BribeAmount($category)],
            ])->validate();
        }

        // Old clients can change category without knowing about monetary input.
        // Do not retain an amount when a draft moves to an unrelated category.
        if (array_key_exists('category', $filtered) && ! in_array($category, BribeAmount::CATEGORIES, true)) {
            $filtered['bribe_amount'] = null;
        }

        if (! empty($filtered['institution_id'])) {
            $institution = Institution::query()
                ->active()
                ->find($filtered['institution_id']);

            if ($institution !== null && empty($filtered['institution_name'])) {
                $filtered['institution_name'] = $institution->name;
            }
        }

        return $filtered;
    }

    private function recordHistory(
        Report $report,
        ?User $actor,
        ?ReportStatus $from,
        ReportStatus $to,
        ?string $note = null
    ): void {
        ReportStatusHistory::create([
            'report_id' => $report->id,
            'changed_by' => $actor?->id,
            'from_status' => $from?->value,
            'to_status' => $to->value,
            'note' => $note,
            'created_at' => now(),
        ]);
    }
}
