<?php

namespace App\Observers;

use App\Models\PublicCaseSummary;
use Illuminate\Support\Facades\Cache;

class PublicCaseSummaryObserver
{
    public function saved(PublicCaseSummary $summary): void
    {
        $this->bumpVersion();
    }

    public function deleted(PublicCaseSummary $summary): void
    {
        $this->bumpVersion();
    }

    private function bumpVersion(): void
    {
        $current = (int) Cache::get('heatmap:cache_version', 1);
        Cache::forever('heatmap:cache_version', $current + 1);
    }
}
