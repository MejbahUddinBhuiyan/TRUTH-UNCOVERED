<?php

namespace App\Console\Commands;

use App\Models\Institution;
use App\Services\Trust\TrustScoreRecalculator;
use Illuminate\Console\Command;

class TrustRecalculate extends Command
{
    protected $signature = 'trust:recalculate
                            {institution? : Institution UUID}
                            {--all : Recalculate every institution}';

    protected $description = 'Recalculate Community Trust Scores (safe to run any number of times)';

    public function handle(TrustScoreRecalculator $recalculator): int
    {
        if ($this->option('all')) {
            $count = 0;

            Institution::query()->orderBy('id')->each(function (Institution $institution) use ($recalculator, &$count) {
                $recalculator->recalculate($institution, 'console_all');
                $count++;
            });

            $this->info("Recalculated {$count} institution(s).");

            return self::SUCCESS;
        }

        $uuid = $this->argument('institution');

        if (! $uuid) {
            $this->error('Give an institution UUID or use --all.');

            return self::INVALID;
        }

        $institution = Institution::where('uuid', $uuid)->first();

        if (! $institution) {
            $this->error("No institution with UUID {$uuid}.");

            return self::FAILURE;
        }

        $score = $recalculator->recalculate($institution, 'console');

        $this->table(
            ['Institution', 'Status', 'Score', 'Eligible cases', 'Version'],
            [[
                $institution->name,
                $score->status->value,
                $score->score ?? '—',
                $score->eligible_case_count,
                $score->calculation_version,
            ]]
        );

        return self::SUCCESS;
    }
}
