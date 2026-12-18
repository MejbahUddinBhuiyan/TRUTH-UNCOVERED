<?php

namespace App\Services\Notifications;

use App\Enums\ReportStatus;
use App\Models\EmailNotification;
use App\Models\Organization;
use App\Models\Report;

/**
 * Builds privacy-safe EN/BN email content. Emails never contain the incident
 * description, evidence, reporter identity, internal notes, IDs or secrets;
 * they ask the citizen to sign in to read details.
 */
class EmailContentRenderer
{
    /** @return array{subject: string, html: string, text: string} */
    public function render(EmailNotification $notification): array
    {
        $locale = in_array($notification->locale, ['en', 'bn'], true) ? $notification->locale : 'en';
        $previous = app()->getLocale();
        app()->setLocale($locale);

        try {
            $data = $this->data($notification);

            return [
                'subject' => $data['subject'],
                'html' => view('emails.notifications.html', $data)->render(),
                'text' => view('emails.notifications.text', $data)->render(),
            ];
        } finally {
            app()->setLocale($previous);
        }
    }

    /** @return array<string, mixed> */
    public function data(EmailNotification $notification): array
    {
        $report = $notification->report_id ? Report::withTrashed()->find($notification->report_id) : null;
        $context = $notification->context ?? [];
        $suffix = $report?->reference ? mb_substr((string) $report->reference, -4) : null;

        [$subjectKey, $headline, $body] = match ($notification->event) {
            'report.evidence_requested' => ['evidence_requested', __('multi_admin.email.evidence_requested.headline'), __('multi_admin.email.evidence_requested.body')],
            'report.organization_assigned' => ['organization_assigned', __('multi_admin.email.organization_assigned.headline'), __('multi_admin.email.organization_assigned.body', [
                'organization' => Organization::query()->where('uuid', $context['organization'] ?? '')->first()?->displayName() ?? __('multi_admin.email.organization_fallback'),
            ])],
            'report.progress_updated' => ['progress_updated', __('multi_admin.email.progress_updated.headline'), __('multi_admin.email.progress_updated.body')],
            'report.evidence_response_received' => ['evidence_response_received', __('multi_admin.email.evidence_response_received.headline'), __('multi_admin.email.evidence_response_received.body')],
            default => ['status_changed', __('multi_admin.email.status_changed.headline'), __('multi_admin.email.status_changed.body', [
                'status' => ReportStatus::tryFrom((string) ($context['status'] ?? ''))?->label() ?? __('multi_admin.email.status_fallback'),
            ])],
        };

        return [
            'subject' => __('multi_admin.email.'.$subjectKey.'.subject'),
            'headline' => $headline,
            'body' => $body,
            'referenceHint' => $suffix ? __('multi_admin.email.reference_hint', ['suffix' => $suffix]) : null,
            // Admin recipients go to the admin queue; citizens to their own reports. No IDs in links.
            'actionUrl' => $notification->event === 'report.evidence_response_received' ? route('admin.reports.index', ['evidence_request' => 'responded']) : route('reports.index'),
            'actionLabel' => __('multi_admin.email.action'),
            'privacyNote' => __('multi_admin.email.privacy_note'),
            'footer' => __('multi_admin.email.footer'),
            'appName' => 'Truth Uncovered',
            'locale' => app()->getLocale(),
        ];
    }
}
