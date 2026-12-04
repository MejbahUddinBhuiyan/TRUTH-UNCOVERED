<?php

namespace Tests\Unit\Reports;

use App\Models\Report;
use App\Services\Reports\ReportReferenceGenerator;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ReportReferenceGeneratorTest extends TestCase
{
    use RefreshDatabase;

    public function test_generates_first_reference_for_year(): void
    {
        $generator = app(ReportReferenceGenerator::class);

        $reference = $generator->nextForYear(CarbonImmutable::create(2026, 12, 4));

        $this->assertSame('TU-REP-2026-000001', $reference);
    }

    public function test_increments_sequentially_and_avoids_soft_deleted_collisions(): void
    {
        $first = Report::factory()->submitted('TU-REP-2026-000001')->create();
        $second = Report::factory()->submitted('TU-REP-2026-000002')->create();
        $second->delete();

        // Another year must not affect 2026 sequence.
        Report::factory()->submitted('TU-REP-2025-000099')->create();

        $generator = app(ReportReferenceGenerator::class);
        $next = $generator->nextForYear(CarbonImmutable::create(2026, 12, 4));

        $this->assertSame('TU-REP-2026-000003', $next);
        $this->assertNotSame($first->reference, $next);
    }
}
