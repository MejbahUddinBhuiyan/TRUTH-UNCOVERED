<?php

namespace App\Services;

use App\Models\PublicCaseSummary;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

class PublicReportPublicationService
{
    /**
     * Synchronize one report from a trusted review workflow.
     *
     * Never call this method directly with an untrusted
     * citizen request. Approval and privacy clearance
     * must be confirmed by the review module first.
     *
     * @param  array<string, mixed>  $reviewedReport
     */
    public function sync(array $reviewedReport): ?PublicCaseSummary
    {
        // Validate the review decision.
        $decision = Validator::make($reviewedReport, [
            'reference' => [
                'required',
                'string',
                'max:80',
                'regex:/^[A-Za-z0-9-]+$/',
            ],
            'approval_status' => [
                'required',
                'string',
                Rule::in(['pending', 'approved', 'rejected']),
            ],
            'publication_requested' => [
                'required',
                'boolean',
            ],
            'privacy_cleared' => [
                'required',
                'boolean',
            ],
        ])->validate();

        $canPublish =
            $decision['approval_status'] === 'approved'
            && $decision['publication_requested'] === true
            && $decision['privacy_cleared'] === true;

        // A report that cannot be published must be hidden.
        if (! $canPublish) {
            return DB::transaction(function () use ($decision) {
                $report = PublicCaseSummary::query()
                    ->where('reference', $decision['reference'])
                    ->lockForUpdate()
                    ->first();

                // Do not create an unpublished directory record.
                if ($report === null) {
                    return null;
                }

                $report->fill([
                    'approval_status' => $decision['approval_status'],
                    'visibility' => 'hidden',
                    'published_at' => null,
                ]);

                $report->save();

                return $report->refresh();
            });
        }

        // Only approved, privacy-cleared summaries get here.
        $publicData = Validator::make($reviewedReport, [
            'title' => [
                'required',
                'string',
                'max:255',
            ],
            'summary' => [
                'required',
                'string',
                'max:5000',
            ],
            'category' => [
                'required',
                'string',
                'max:100',
            ],
            'division' => [
                'required',
                'string',
                'max:100',
            ],
            'district' => [
                'nullable',
                'string',
                'max:100',
            ],
            'institution_name' => [
                'nullable',
                'string',
                'max:255',
            ],
            'incident_date' => [
                'nullable',
                'date_format:Y-m-d',
            ],
        ])->validate();

        // Explicit whitelist: never copy reporter details,
        // attachments, private evidence, or internal notes.
        $safeFields = [
            'title' => $publicData['title'],
            'summary' => $publicData['summary'],
            'category' => $publicData['category'],
            'division' => $publicData['division'],
            'district' => $publicData['district'] ?? null,
            'institution_name' => $publicData['institution_name'] ?? null,
            'incident_date' => $publicData['incident_date'] ?? null,
            'approval_status' => 'approved',
            'visibility' => 'published',
        ];

        return DB::transaction(function () use (
            $decision,
            $safeFields
        ) {
            $report = PublicCaseSummary::query()
                ->where('reference', $decision['reference'])
                ->lockForUpdate()
                ->first();

            if ($report !== null) {
                $report->fill([
                    ...$safeFields,
                    // Keep original publication date
                    // when synchronizing an existing report.
                    'published_at' => $report->published_at ?? now(),
                ]);

                $report->save();

                return $report->refresh();
            }

            return PublicCaseSummary::create([
                'reference' => $decision['reference'],
                ...$safeFields,
                'published_at' => now(),
            ]);
        });
    }
}
