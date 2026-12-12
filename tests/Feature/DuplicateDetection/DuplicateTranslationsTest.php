<?php

namespace Tests\Feature\DuplicateDetection;

use App\Models\DuplicateReportMatch;
use Illuminate\Support\Arr;
use Tests\TestCase;

class DuplicateTranslationsTest extends TestCase
{
    public function test_english_and_bangla_files_have_identical_keys(): void
    {
        $en = array_keys(Arr::dot(require base_path('lang/en/duplicates.php')));
        $bn = array_keys(Arr::dot(require base_path('lang/bn/duplicates.php')));

        sort($en);
        sort($bn);
        $this->assertSame($en, $bn);
    }

    public function test_every_translation_key_used_in_views_and_code_exists(): void
    {
        $en = Arr::dot(require base_path('lang/en/duplicates.php'));
        $files = array_merge(
            glob(base_path('resources/views/admin/duplicates/*.blade.php')),
            [base_path('app/Http/Controllers/Admin/DuplicateReportController.php'),
                base_path('app/Http/Requests/Admin/DuplicateDecisionRequest.php')],
        );

        $missing = [];
        foreach ($files as $file) {
            preg_match_all("/__\\('duplicates\\.([A-Za-z0-9_.]+)'\\)/", file_get_contents($file), $m);
            foreach ($m[1] as $key) {
                $exists = array_key_exists($key, $en)
                    || collect(array_keys($en))->contains(fn ($k) => str_starts_with($k, $key.'.'));
                if (! $exists) {
                    $missing[] = $key;
                }
            }
        }

        $this->assertSame([], $missing);
    }

    public function test_every_reason_code_and_status_has_a_translation(): void
    {
        $en = Arr::dot(require base_path('lang/en/duplicates.php'));

        foreach (DuplicateReportMatch::REASON_CODES as $code) {
            $this->assertArrayHasKey('reasons.'.$code, $en);
        }
        foreach (DuplicateReportMatch::STATUSES as $s) {
            $this->assertArrayHasKey('review_status.'.$s, $en);
        }
    }
}
