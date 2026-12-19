<?php

namespace App\Services\Heatmap;

use App\Enums\ReportCategory;
use App\Models\PublicCaseSummary;
use App\Support\BangladeshGeo;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Cache;

class IncidentHeatmapService
{
    public const MINIMUM_GROUP_SIZE = 5;

    /**
     * Aggregate approved public incidents into privacy-protected regional
     * clusters & GeoJSON features. Never returns private report fields or
     * counts smaller than MINIMUM_GROUP_SIZE.
     *
     * @param  array<string, mixed>  $filters
     * @return array<string, mixed>
     */
    public function aggregate(array $filters): array
    {
        $placeInput = isset($filters['place']) && is_string($filters['place'])
            ? trim($filters['place'])
            : '';

        $normalizedFilters = [
            'place' => $placeInput !== '' ? mb_substr($placeInput, 0, 100) : null,
            'division' => isset($filters['division']) && $filters['division'] !== '' ? (string) $filters['division'] : null,
            'district' => isset($filters['district']) && $filters['district'] !== '' ? (string) $filters['district'] : null,
            'category' => isset($filters['category']) && $filters['category'] !== '' ? (string) $filters['category'] : null,
            'start_date' => isset($filters['start_date']) && $filters['start_date'] !== '' ? (string) $filters['start_date'] : null,
            'end_date' => isset($filters['end_date']) && $filters['end_date'] !== '' ? (string) $filters['end_date'] : null,
        ];

        $version = (int) Cache::get('heatmap:cache_version', 1);
        $cacheKey = 'heatmap:v'.$version.':'.hash('sha256', json_encode($normalizedFilters, JSON_THROW_ON_ERROR));
        $ttl = max(30, (int) config('maptiler.heatmap.cache_ttl_seconds', 300));

        return Cache::remember($cacheKey, $ttl, fn (): array => $this->compute($normalizedFilters));
    }

    /**
     * @param  array{division: ?string, district: ?string, category: ?string, start_date: ?string, end_date: ?string}  $filters
     * @return array<string, mixed>
     */
    private function compute(array $filters): array
    {
        $minSize = max(5, (int) config('maptiler.heatmap.minimum_group_size', self::MINIMUM_GROUP_SIZE));
        $intensityCap = max($minSize, (int) config('maptiler.heatmap.intensity_reference_cap', 50));

        $resolvedPlace = $this->resolveSearchLocation($filters);

        $publicBase = PublicCaseSummary::query()->publiclyVisible();
        $filteredQuery = $this->applyFilters(clone $publicBase, $filters, $resolvedPlace);

        $publicTotal = (clone $publicBase)->count();
        $filteredRows = (clone $filteredQuery)
            ->select(['reference', 'division', 'district', 'category', 'incident_date'])
            ->get();

        // Deduplicate by reference defensively so an incident is never counted twice.
        $uniqueRows = $filteredRows->unique('reference')->values();
        $totalMatched = $uniqueRows->count();
        $hasFilters = collect($filters)->contains(fn ($value) => $value !== null);
        $complement = $hasFilters ? max(0, $publicTotal - $totalMatched) : 0;

        $globallyWithheld = $totalMatched < $minSize
            || ($complement > 0 && $complement < $minSize);

        if ($globallyWithheld) {
            return $this->buildResponse(
                total: null,
                withheld: true,
                empty: $totalMatched === 0,
                suppressedRegionsPresent: $totalMatched > 0,
                granularity: 'suppressed',
                regions: [],
                categoryBreakdown: [],
                searchLocation: $resolvedPlace,
                filters: $filters,
                minSize: $minSize,
                intensityCap: $intensityCap,
            );
        }

        // Aggregate district-level buckets where district is valid & belongs to division.
        $districtBuckets = [];
        $divisionBuckets = [];
        $unmappedDistrictCount = 0;

        foreach ($uniqueRows as $row) {
            $canonicalDivision = BangladeshGeo::normalizeDivision($row->division);
            if ($canonicalDivision === null) {
                $unmappedDistrictCount++;

                continue;
            }

            if (! isset($divisionBuckets[$canonicalDivision])) {
                $divisionBuckets[$canonicalDivision] = [
                    'count' => 0,
                    'categories' => [],
                ];
            }
            $divisionBuckets[$canonicalDivision]['count']++;
            if (in_array($row->category, ReportCategory::values(), true)) {
                $divisionBuckets[$canonicalDivision]['categories'][$row->category]
                    = ($divisionBuckets[$canonicalDivision]['categories'][$row->category] ?? 0) + 1;
            }

            $canonicalDistrict = BangladeshGeo::normalizeDistrict($row->district, $canonicalDivision);
            if ($canonicalDistrict === null) {
                $unmappedDistrictCount++;

                continue;
            }

            $districtKey = $canonicalDivision.'|'.$canonicalDistrict;
            if (! isset($districtBuckets[$districtKey])) {
                $districtBuckets[$districtKey] = [
                    'division' => $canonicalDivision,
                    'district' => $canonicalDistrict,
                    'count' => 0,
                    'categories' => [],
                ];
            }
            $districtBuckets[$districtKey]['count']++;
            if (in_array($row->category, ReportCategory::values(), true)) {
                $districtBuckets[$districtKey]['categories'][$row->category]
                    = ($districtBuckets[$districtKey]['categories'][$row->category] ?? 0) + 1;
            }
        }

        $districtVisible = [];
        $districtSuppressed = $unmappedDistrictCount > 0;
        foreach ($districtBuckets as $bucket) {
            if ($bucket['count'] < $minSize) {
                $districtSuppressed = true;

                continue;
            }

            $coord = BangladeshGeo::districtCentroid($bucket['district']);
            if ($coord === null) {
                $districtSuppressed = true;

                continue;
            }

            $districtVisible[] = $this->formatRegion(
                level: 'district',
                division: $bucket['division'],
                district: $bucket['district'],
                count: $bucket['count'],
                coord: $coord,
                categories: $bucket['categories'],
                minSize: $minSize,
                intensityCap: $intensityCap,
            );
        }

        // Fall back to division-level aggregation only when no district bucket met the threshold
        // (e.g., division-only reports or evenly spread small districts within an eligible division).
        $granularity = 'district';
        $regions = $districtVisible;
        $suppressedPresent = $districtSuppressed;

        if ($regions === []) {
            $granularity = 'division';
            $divisionVisible = [];
            $divisionSuppressed = $unmappedDistrictCount > 0 && count($divisionBuckets) === 0;

            foreach ($divisionBuckets as $divisionName => $bucket) {
                if ($bucket['count'] < $minSize) {
                    $divisionSuppressed = true;

                    continue;
                }

                $coord = BangladeshGeo::divisionCentroid($divisionName);
                if ($coord === null) {
                    $divisionSuppressed = true;

                    continue;
                }

                $divisionVisible[] = $this->formatRegion(
                    level: 'division',
                    division: $divisionName,
                    district: null,
                    count: $bucket['count'],
                    coord: $coord,
                    categories: $bucket['categories'],
                    minSize: $minSize,
                    intensityCap: $intensityCap,
                );
            }

            $regions = $divisionVisible;
            $suppressedPresent = $divisionSuppressed;
        }

        usort($regions, fn (array $a, array $b) => $b['count'] <=> $a['count'] ?: strcmp($a['label'], $b['label']));

        // Prevent hidden bucket count reconstruction via subtraction:
        // withhold headline total whenever any small region or unmapped group is suppressed.
        $safeTotal = $suppressedPresent || $regions === [] ? null : $totalMatched;

        $categoryBreakdown = [];
        if ($regions !== []) {
            $categoryCounts = [];
            foreach ($uniqueRows as $row) {
                if (in_array($row->category, ReportCategory::values(), true)) {
                    $categoryCounts[$row->category] = ($categoryCounts[$row->category] ?? 0) + 1;
                }
            }
            $categoryBreakdown = $this->formatCategoryBreakdown($categoryCounts, $minSize);
        }

        return $this->buildResponse(
            total: $safeTotal,
            withheld: $regions === [],
            empty: false,
            suppressedRegionsPresent: $suppressedPresent,
            granularity: $regions === [] ? 'suppressed' : $granularity,
            regions: $regions,
            categoryBreakdown: $categoryBreakdown,
            searchLocation: $resolvedPlace,
            filters: $filters,
            minSize: $minSize,
            intensityCap: $intensityCap,
        );
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return array{label: string, level: string, division: string, district: ?string, lat: float, lng: float}|null
     */
    private function resolveSearchLocation(array $filters): ?array
    {
        if (! empty($filters['place'])) {
            $matched = BangladeshGeo::resolvePlace($filters['place']);
            if ($matched !== null) {
                return $matched;
            }
        }

        if (! empty($filters['district'])) {
            $coord = BangladeshGeo::districtCentroid($filters['district']);
            if ($coord !== null) {
                $division = $filters['division'] ?? BangladeshGeo::divisionForDistrict($filters['district']) ?? '';

                return [
                    'label' => $filters['district'],
                    'level' => 'district',
                    'division' => $division,
                    'district' => $filters['district'],
                    'lat' => $coord['lat'],
                    'lng' => $coord['lng'],
                ];
            }
        }

        if (! empty($filters['division'])) {
            $coord = BangladeshGeo::divisionCentroid($filters['division']);
            if ($coord !== null) {
                return [
                    'label' => $filters['division'],
                    'level' => 'division',
                    'division' => $filters['division'],
                    'district' => null,
                    'lat' => $coord['lat'],
                    'lng' => $coord['lng'],
                ];
            }
        }

        return null;
    }

    /**
     * @param  array<string, mixed>  $filters
     * @param  array<string, mixed>|null  $resolvedPlace
     */
    private function applyFilters(Builder $query, array $filters, ?array $resolvedPlace = null): Builder
    {
        if ($filters['place'] !== null) {
            if ($resolvedPlace !== null && $resolvedPlace['district'] !== null) {
                $query->whereIn('district', BangladeshGeo::districtQueryValues($resolvedPlace['district']));
            } elseif ($resolvedPlace !== null) {
                $query->whereIn('division', BangladeshGeo::divisionQueryValues($resolvedPlace['division']));
            } else {
                $like = '%'.addcslashes($filters['place'], '\\%_').'%';
                $query->where(function (Builder $sub) use ($like): void {
                    $sub->where('district', 'like', $like)
                        ->orWhere('division', 'like', $like)
                        ->orWhere('institution_name', 'like', $like)
                        ->orWhere('title', 'like', $like);
                });
            }
        }

        if ($filters['division'] !== null) {
            $query->whereIn('division', BangladeshGeo::divisionQueryValues($filters['division']));
        }

        if ($filters['district'] !== null) {
            $query->whereIn('district', BangladeshGeo::districtQueryValues($filters['district']));
        }

        if ($filters['category'] !== null) {
            $query->where('category', $filters['category']);
        }

        if ($filters['start_date'] !== null || $filters['end_date'] !== null) {
            $query->whereNotNull('incident_date');
        }

        if ($filters['start_date'] !== null) {
            $query->whereDate('incident_date', '>=', $filters['start_date']);
        }

        if ($filters['end_date'] !== null) {
            $query->whereDate('incident_date', '<=', $filters['end_date']);
        }

        return $query;
    }

    /**
     * @param  array{lat: float, lng: float}  $coord
     * @param  array<string, int>  $categories
     * @return array<string, mixed>
     */
    private function formatRegion(
        string $level,
        string $division,
        ?string $district,
        int $count,
        array $coord,
        array $categories,
        int $minSize,
        int $intensityCap,
    ): array {
        $tier = match (true) {
            $count >= 50 => 'very_high',
            $count >= 25 => 'high',
            $count >= 10 => 'moderate',
            default => 'low',
        };

        $weight = round(min(1.0, max(0.2, $count / $intensityCap)), 4);

        // Omit small category sub-counts (< minSize) so suppressed categories inside a region never leak.
        $safeTopCategory = null;
        if ($categories !== []) {
            arsort($categories);
            $topCat = array_key_first($categories);
            $topCatCount = $categories[$topCat] ?? 0;
            $remainingOther = $count - $topCatCount;
            if ($topCatCount >= $minSize && ($remainingOther === 0 || $remainingOther >= $minSize)) {
                $safeTopCategory = $topCat;
            }
        }

        $safeCategories = $this->formatCategoryBreakdown($categories, $minSize);

        return [
            'level' => $level,
            'division' => $division,
            'district' => $district,
            'label' => $district ?? $division,
            'count' => $count,
            'lat' => $coord['lat'],
            'lng' => $coord['lng'],
            'weight' => $weight,
            'tier' => $tier,
            'dominant_category' => $safeTopCategory,
            'categories' => $safeCategories,
        ];
    }

    /**
     * @param  array<string, int>  $counts
     * @return list<array{category: string, count: int}>
     */
    private function formatCategoryBreakdown(array $counts, int $minSize): array
    {
        if ($counts === []) {
            return [];
        }

        arsort($counts);
        $list = [];
        foreach ($counts as $category => $catCount) {
            if ($catCount >= $minSize) {
                $list[] = [
                    'category' => (string) $category,
                    'count' => (int) $catCount,
                ];
            }
        }

        return $list;
    }

    /**
     * @param  list<array<string, mixed>>  $regions
     * @param  list<array{category: string, count: int}>  $categoryBreakdown
     * @param  array<string, mixed>|null  $searchLocation
     * @param  array<string, mixed>  $filters
     * @return array<string, mixed>
     */
    private function buildResponse(
        ?int $total,
        bool $withheld,
        bool $empty,
        bool $suppressedRegionsPresent,
        string $granularity,
        array $regions,
        array $categoryBreakdown,
        ?array $searchLocation,
        array $filters,
        int $minSize,
        int $intensityCap,
    ): array {
        $features = array_map(fn (array $region): array => [
            'type' => 'Feature',
            'geometry' => [
                'type' => 'Point',
                // GeoJSON RFC 7946 strictly orders coordinates as [longitude, latitude].
                'coordinates' => [$region['lng'], $region['lat']],
            ],
            'properties' => [
                'level' => $region['level'],
                'division' => $region['division'],
                'district' => $region['district'],
                'label' => $region['label'],
                'count' => $region['count'],
                'weight' => $region['weight'],
                'tier' => $region['tier'],
                'dominant_category' => $region['dominant_category'],
                'categories' => $region['categories'],
            ],
        ], $regions);

        return [
            'summary' => [
                'total' => $total,
                'publishable_regions' => count($regions),
                'granularity' => $granularity,
                'withheld' => $withheld,
                'empty' => $empty,
                'suppressed_regions_present' => $suppressedRegionsPresent,
            ],
            'search_location' => $searchLocation,
            'filters' => $filters,
            'category_breakdown' => $categoryBreakdown,
            'regions' => $regions,
            'heatmap_points' => array_map(fn (array $region): array => [
                $region['lat'],
                $region['lng'],
                $region['weight'],
            ], $regions),
            'geojson' => [
                'type' => 'FeatureCollection',
                'features' => $features,
            ],
            'scale' => [
                'mode' => 'absolute_fixed_cap',
                'reference_cap' => $intensityCap,
                'tiers' => [
                    ['key' => 'low', 'min' => $minSize, 'max' => 9],
                    ['key' => 'moderate', 'min' => 10, 'max' => 24],
                    ['key' => 'high', 'min' => 25, 'max' => 49],
                    ['key' => 'very_high', 'min' => 50, 'max' => null],
                ],
            ],
            'privacy' => [
                'minimum_group_size' => $minSize,
                'aggregation_level' => 'administrative_centroid',
                'withheld_value' => null,
                'geo_source' => config('bangladesh_geo.source'),
            ],
        ];
    }
}
