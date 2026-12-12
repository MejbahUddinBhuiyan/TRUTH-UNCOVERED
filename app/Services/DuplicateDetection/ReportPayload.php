<?php

namespace App\Services\DuplicateDetection;

use App\Models\Report;

/**
 * The ONLY fields that ever leave Laravel for the AI service.
 * No names, emails, user ids, evidence, tokens or reference codes.
 */
class ReportPayload
{
    public const FIELDS = [
        'id', 'title', 'description', 'category', 'incident_date', 'incident_time',
        'latitude', 'longitude', 'division', 'district', 'upazila_or_location',
    ];

    /**
     * @return array<string, mixed>
     */
    public static function from(Report $report): array
    {
        return [
            'id' => $report->id,
            'title' => (string) $report->title,
            'description' => (string) $report->description,
            'category' => $report->category?->value,
            'incident_date' => $report->incident_date?->toDateString(),
            'incident_time' => $report->incident_time,
            'latitude' => $report->latitude,
            'longitude' => $report->longitude,
            'division' => $report->division,
            'district' => $report->district,
            'upazila_or_location' => $report->upazila_or_location,
        ];
    }

    /**
     * Fingerprint of everything that can change a similarity result.
     *
     * @param  array<string, mixed>  $payload
     */
    public static function fingerprint(array $payload): string
    {
        unset($payload['id']);
        ksort($payload);

        return hash('sha256', json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
    }
}
