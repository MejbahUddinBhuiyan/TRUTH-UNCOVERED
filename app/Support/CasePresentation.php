<?php

namespace App\Support;

use App\Enums\CaseStage;
use App\Models\Report;
use Illuminate\Support\Carbon;

/** Read-only display decisions; the case service remains the authority. */
class CasePresentation
{
    public static function date(?string $timestamp): string
    {
        if ($timestamp === null || $timestamp === '') {
            return __('cases.ui.not_recorded');
        }

        $text = Carbon::parse($timestamp)->timezone('Asia/Dhaka')->locale(app()->getLocale())
            ->translatedFormat('j F Y, g:i a');

        return app()->getLocale() === 'bn'
            ? strtr($text, array_combine(range(0, 9), ['০', '১', '২', '৩', '৪', '৫', '৬', '৭', '৮', '৯']))
            : $text;
    }

    public static function lastUpdated(Report $report): ?string
    {
        $times = array_filter([
            $report->updated_at?->toISOString(), $report->submitted_at?->toISOString(),
            $report->follow_ups_max_submitted_at === null ? null
                : Carbon::parse($report->follow_ups_max_submitted_at)->toISOString(),
        ]);
        sort($times, SORT_STRING);

        return $times === [] ? null : end($times);
    }

    public static function explanation(array $case): string
    {
        $status = $case['report_status'];
        $key = in_array($status, ['under_review', 'needs_info', 'rejected'], true)
            ? $status : $case['case_stage'];

        return __('cases.ui.explanation_'.$key);
    }

    /** Never infer a completed investigation from a later stage. */
    public static function progress(array $case): array
    {
        $recorded = [];
        foreach ($case['timeline'] as $event) {
            if (in_array($event['type'], ['submission', 'case_stage_changed'], true)
                && isset($event['case_stage'])) {
                $recorded[$event['case_stage']] = $event['occurred_at'];
            }
        }
        $values = CaseStage::values();
        $currentIndex = array_search($case['case_stage'], $values, true);
        $rejected = $case['report_status'] === 'rejected';
        $result = [];
        foreach ($values as $index => $stage) {
            $state = match (true) {
                ! $rejected && $stage === $case['case_stage'] => 'current',
                isset($recorded[$stage]) => 'completed',
                $rejected || $currentIndex === false || $index < $currentIndex => 'unrecorded',
                default => 'upcoming',
            };
            $result[] = ['stage' => $stage, 'state' => $state, 'occurred_at' => $recorded[$stage] ?? null];
        }

        return $result;
    }
}
