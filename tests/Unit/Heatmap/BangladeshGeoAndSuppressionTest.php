<?php

namespace Tests\Unit\Heatmap;

use App\Support\Bangladesh;
use App\Support\BangladeshGeo;
use Illuminate\Support\Arr;
use Tests\TestCase;

class BangladeshGeoAndSuppressionTest extends TestCase
{
    public function test_all_eight_divisions_and_64_districts_have_valid_coordinates_in_bangladesh_bounds(): void
    {
        $divisions = Bangladesh::divisions();
        $this->assertCount(8, $divisions);

        foreach ($divisions as $division) {
            $coord = BangladeshGeo::divisionCentroid($division);
            $this->assertNotNull($coord, "Missing division centroid for {$division}");
            $this->assertGreaterThanOrEqual(20.30, $coord['lat']);
            $this->assertLessThanOrEqual(26.80, $coord['lat']);
            $this->assertGreaterThanOrEqual(87.90, $coord['lng']);
            $this->assertLessThanOrEqual(92.90, $coord['lng']);
        }

        $districts = Bangladesh::districts();
        $this->assertCount(64, $districts);

        foreach ($districts as $district) {
            $coord = BangladeshGeo::districtCentroid($district);
            $this->assertNotNull($coord, "Missing district centroid for {$district}");
            $this->assertGreaterThanOrEqual(20.30, $coord['lat']);
            $this->assertLessThanOrEqual(26.80, $coord['lat']);
            $this->assertGreaterThanOrEqual(87.90, $coord['lng']);
            $this->assertLessThanOrEqual(92.90, $coord['lng']);
        }
    }

    public function test_legacy_division_and_district_spellings_normalize_safely(): void
    {
        $this->assertSame('Chattogram', BangladeshGeo::normalizeDivision('Chittagong'));
        $this->assertSame('Barishal', BangladeshGeo::normalizeDivision('barisal'));
        $this->assertSame('Cumilla', BangladeshGeo::normalizeDistrict('Comilla', 'Chattogram'));
        $this->assertSame('Bogura', BangladeshGeo::normalizeDistrict('Bogra', 'Rajshahi'));
        $this->assertSame('Jashore', BangladeshGeo::normalizeDistrict('jessore', 'Khulna'));

        // Cross-division mismatch must fail cleanly instead of mapping to an arbitrary district.
        $this->assertNull(BangladeshGeo::normalizeDistrict('Cumilla', 'Dhaka'));
        $this->assertNull(BangladeshGeo::normalizeDivision('Atlantis'));
    }

    public function test_heatmap_en_and_bn_translation_keys_match_exactly(): void
    {
        $en = array_keys(Arr::dot(require base_path('lang/en/heatmap.php')));
        $bn = array_keys(Arr::dot(require base_path('lang/bn/heatmap.php')));
        sort($en);
        sort($bn);

        $this->assertSame($en, $bn);
    }
}
