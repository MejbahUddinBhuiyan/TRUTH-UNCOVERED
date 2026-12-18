<?php

namespace App\Services\ImpactStories;

use App\Models\ImpactStory;
use App\Models\Report;

/**
 * Backend privacy check for public story text. It complements (never replaces)
 * the reviewer's checklist by blocking obvious private identifiers.
 */
class PublicTextPrivacyScanner
{
    /** @return list<string> translation keys under impact.privacy_issues */
    public function issues(ImpactStory $story, ?Report $report = null): array
    {
        $report ??= $story->report;
        $text = '';
        foreach (ImpactStory::PUBLIC_FIELDS as $field) {
            $value = $story->getAttribute($field);
            $text .= ' '.(is_string($value) ? $value : '');
        }
        // The outcome card is public too. Never scan or display internal notes here.
        $outcome = $story->caseOutcome;
        $text .= ' '.$outcome?->public_summary_en.' '.$outcome?->public_summary_bn;
        $text = $this->asciiDigits($text);
        $lower = mb_strtolower($text);
        $issues = [];

        if ($report !== null) {
            if (filled($report->reference) && str_contains($lower, mb_strtolower((string) $report->reference))) {
                $issues[] = 'reference';
            }
            if (filled($report->uuid) && str_contains($lower, mb_strtolower((string) $report->uuid))) {
                $issues[] = 'internal_id';
            }
            $owner = $report->user;
            if ($owner !== null && mb_strlen((string) $owner->name) >= 4 && str_contains($lower, mb_strtolower((string) $owner->name))) {
                $issues[] = 'reporter_name';
            }
        }
        if (preg_match('/[A-Z0-9._%+\-]+@[A-Z0-9.\-]+\.[A-Z]{2,}/i', $text)) {
            $issues[] = 'email';
        }
        if (preg_match('/(?:\+?880|\b0)1[3-9]\d{8}\b/', preg_replace('/[\s\-]/', '', $text) ?? '')) {
            $issues[] = 'phone';
        }
        if (preg_match('/\b\d{10,17}\b/', $text)) {
            $issues[] = 'id_number';
        }
        if (preg_match('/(৳|\btk\.?|\bbdt\b|\btaka\b|টাকা)\s*\d|\d[\d,]*\s*(৳|\btk\b|\bbdt\b|\btaka\b|টাকা)/iu', $text)) {
            $issues[] = 'amount';
        }
        if (preg_match('/\bTU-REP-\d{4}-\d+/i', $text)) {
            $issues[] = 'reference';
        }

        return array_values(array_unique($issues));
    }

    private function asciiDigits(string $text): string
    {
        return strtr($text, ['০' => '0', '১' => '1', '২' => '2', '৩' => '3', '৪' => '4', '৫' => '5', '৬' => '6', '৭' => '7', '৮' => '8', '৯' => '9']);
    }
}
