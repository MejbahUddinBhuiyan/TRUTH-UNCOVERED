<?php

namespace App\Services\Analytics;

use App\Enums\ReportCategory;
use App\Support\Bangladesh;
use Illuminate\Support\Carbon;

class AnalyticsSummaryPayload
{
    public function make(array $incidents, array $calculator, array $filters, string $locale): array
    {
        $statistics = [];
        $sentences = [];
        $add = function (string $key, array $values) use (&$sentences, $locale): void {
            $sentences[] = __('analytics.ai_fact_'.$key, $values, $locale);
        };

        if ($this->countIsPermitted($incidents['total'] ?? null)) {
            $statistics['total'] = $incidents['total'];
            $add('total', ['count' => $this->number($incidents['total'], $locale)]);
            foreach (['by_category', 'by_division', 'by_district', 'by_month'] as $partition) {
                $rows = $incidents[$partition] ?? null;
                if (! is_array($rows) || $rows === []) {
                    continue;
                }
                // Fail closed on an unexpected small/unsafe bucket rather than
                // sending its peers and making a hidden residual recoverable.
                foreach ($rows as $row) {
                    if (! is_array($row) || ! $this->safeRow($partition, $row)) {
                        continue 2;
                    }
                }
                $rows = $partition === 'by_month' ? array_slice($rows, -6) : array_slice($rows, 0, 5);
                foreach ($rows as $row) {
                    $count = $this->number($row['count'], $locale);
                    $safe = ['count' => $row['count']];
                    if ($partition === 'by_category') {
                        $safe['category'] = $row['category'];
                        $add('category', ['count' => $count, 'category' => __('report_making.categories.'.$row['category'], [], $locale)]);
                    } elseif ($partition === 'by_division') {
                        $safe['division'] = $row['division'];
                        $add('division', ['count' => $count, 'division' => $this->place('division', $row['division'], $locale)]);
                    } elseif ($partition === 'by_district') {
                        $safe += ['district' => $row['district'], 'division' => $row['division']];
                        $add('district', [
                            'count' => $count, 'district' => $this->place('district', $row['district'], $locale),
                            'division' => $this->place('division', $row['division'], $locale),
                        ]);
                    } else {
                        $safe['month'] = $row['month'];
                        $month = Carbon::createFromFormat('!Y-m', $row['month'])->locale($locale)->translatedFormat('F Y');
                        $add('month', ['count' => $count, 'month' => $this->digits($month, $locale)]);
                    }
                    $statistics[$partition][] = $safe;
                }
            }
        }

        $amount = $calculator['average_amount_bdt'] ?? null;
        if (($calculator['insufficient_data'] ?? true) === false && ($calculator['currency'] ?? null) === 'BDT'
            && is_string($amount) && preg_match('/\A(?:0|[1-9][0-9]{0,9})\.[0-9]{2}\z/', $amount)
            && $this->countIsPermitted($calculator['eligible_sample_count'] ?? null)) {
            $statistics['bribe_average'] = [
                'currency' => 'BDT', 'average_amount_bdt' => $amount,
                'eligible_sample_count' => $calculator['eligible_sample_count'],
            ];
            $add('average', [
                'amount' => $this->number($amount, $locale),
                'count' => $this->number($calculator['eligible_sample_count'], $locale),
            ]);
        }

        $context = [];
        foreach (['category', 'division', 'district'] as $field) {
            $value = $filters[$field] ?? null;
            $allowed = match ($field) {
                'category' => ReportCategory::values(),
                'division' => Bangladesh::divisions(),
                default => Bangladesh::districts(),
            };
            if (is_string($value) && in_array($value, $allowed, true)) {
                $context[$field] = $value;
            }
        }
        foreach (['start_date' => 'start_month', 'end_date' => 'end_month'] as $date => $month) {
            if (isset($filters[$date]) && is_string($filters[$date]) && preg_match('/\A\d{4}-\d{2}-\d{2}\z/', $filters[$date])) {
                $context[$month] = substr($filters[$date], 0, 7);
            }
        }

        return ['context' => $context, 'statistics' => $statistics, 'allowed_sentences' => $sentences];
    }

    private function countIsPermitted(mixed $count): bool
    {
        return is_int($count) && $count >= 5;
    }

    private function safeRow(string $partition, array $row): bool
    {
        if (! $this->countIsPermitted($row['count'] ?? null)) {
            return false;
        }

        return match ($partition) {
            'by_category' => in_array($row['category'] ?? null, ReportCategory::values(), true),
            'by_division' => in_array($row['division'] ?? null, Bangladesh::divisions(), true),
            'by_district' => is_string($row['district'] ?? null) && is_string($row['division'] ?? null)
                && Bangladesh::districtBelongsTo($row['district'], $row['division']),
            default => is_string($row['month'] ?? null) && preg_match('/\A\d{4}-(0[1-9]|1[0-2])\z/', $row['month']) === 1,
        };
    }

    private function place(string $type, string $name, string $locale): string
    {
        $names = __('trust.'.$type.'_names', [], $locale);

        return is_array($names) ? ($names[$name] ?? $name) : $name;
    }

    private function number(int|string $value, string $locale): string
    {
        $parts = explode('.', (string) $value, 2);
        $whole = preg_replace('/\B(?=(\d{3})+(?!\d))/', ',', $parts[0]);

        return $this->digits($whole.(isset($parts[1]) ? '.'.$parts[1] : ''), $locale);
    }

    private function digits(string $text, string $locale): string
    {
        return $locale === 'bn'
            ? strtr($text, array_combine(range(0, 9), ['০', '১', '২', '৩', '৪', '৫', '৬', '৭', '৮', '৯']))
            : $text;
    }
}
