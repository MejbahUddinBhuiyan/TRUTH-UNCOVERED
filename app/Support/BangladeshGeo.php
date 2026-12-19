<?php

namespace App\Support;

class BangladeshGeo
{
    public static function normalizeDivision(?string $division): ?string
    {
        if (! is_string($division)) {
            return null;
        }

        $trimmed = trim($division);
        if ($trimmed === '') {
            return null;
        }

        foreach (Bangladesh::divisions() as $canonical) {
            if (strcasecmp($canonical, $trimmed) === 0) {
                return $canonical;
            }
        }

        $alias = config('bangladesh_geo.division_aliases.'.strtolower($trimmed));

        return is_string($alias) && in_array($alias, Bangladesh::divisions(), true) ? $alias : null;
    }

    public static function normalizeDistrict(?string $district, ?string $division = null): ?string
    {
        if (! is_string($district)) {
            return null;
        }

        $trimmed = trim($district);
        if ($trimmed === '') {
            return null;
        }

        $candidates = $division !== null ? Bangladesh::districts($division) : Bangladesh::districts();
        foreach ($candidates as $canonical) {
            if (strcasecmp($canonical, $trimmed) === 0) {
                return $canonical;
            }
        }

        $alias = config('bangladesh_geo.district_aliases.'.strtolower($trimmed));
        if (! is_string($alias)) {
            return null;
        }

        if ($division !== null && ! Bangladesh::districtBelongsTo($alias, $division)) {
            return null;
        }

        return in_array($alias, Bangladesh::districts(), true) ? $alias : null;
    }

    /**
     * All accepted raw spellings (canonical + aliases) for querying legacy records.
     *
     * @return list<string>
     */
    public static function divisionQueryValues(string $canonical): array
    {
        $values = [$canonical];
        foreach (config('bangladesh_geo.division_aliases', []) as $alias => $target) {
            if ($target === $canonical) {
                $values[] = ucwords($alias);
                $values[] = $alias;
            }
        }

        return array_values(array_unique($values));
    }

    /**
     * All accepted raw spellings (canonical + aliases) for querying legacy district records.
     *
     * @return list<string>
     */
    public static function districtQueryValues(string $canonical): array
    {
        $values = [$canonical];
        foreach (config('bangladesh_geo.district_aliases', []) as $alias => $target) {
            if ($target === $canonical) {
                $values[] = ucwords($alias);
                $values[] = $alias;
            }
        }

        return array_values(array_unique($values));
    }

    /**
     * Return validated [lat, lng] coordinates for a district centroid, or null.
     *
     * @return array{lat: float, lng: float}|null
     */
    public static function districtCentroid(string $district): ?array
    {
        $coord = config("bangladesh_geo.districts.{$district}");

        return self::validateCoordinatePair($coord);
    }

    /**
     * Return validated [lat, lng] coordinates for a division centroid, or null.
     *
     * @return array{lat: float, lng: float}|null
     */
    public static function divisionCentroid(string $division): ?array
    {
        $coord = config("bangladesh_geo.divisions.{$division}");

        return self::validateCoordinatePair($coord);
    }

    /**
     * Validate that a coordinate pair has numeric lat/lng inside Bangladesh bounds.
     *
     * @return array{lat: float, lng: float}|null
     */
    public static function validateCoordinatePair(mixed $coord): ?array
    {
        if (! is_array($coord) || ! isset($coord['lat'], $coord['lng'])) {
            return null;
        }

        if (! is_numeric($coord['lat']) || ! is_numeric($coord['lng'])) {
            return null;
        }

        $lat = (float) $coord['lat'];
        $lng = (float) $coord['lng'];

        $bounds = config('bangladesh_geo.bounds');
        if (
            $lat < (float) $bounds['min_lat'] || $lat > (float) $bounds['max_lat'] ||
            $lng < (float) $bounds['min_lng'] || $lng > (float) $bounds['max_lng']
        ) {
            return null;
        }

        return [
            'lat' => round($lat, 6),
            'lng' => round($lng, 6),
        ];
    }

    /**
     * Resolve a user-entered place query (English or Bangla division/district/alias)
     * into canonical region metadata and administrative centroid coordinates.
     *
     * @return array{label: string, level: string, division: string, district: ?string, lat: float, lng: float}|null
     */
    public static function resolvePlace(?string $place): ?array
    {
        if (! is_string($place)) {
            return null;
        }

        $trimmed = trim($place);
        if ($trimmed === '') {
            return null;
        }

        foreach (__('trust.district_names', [], 'bn') as $canonical => $bnLabel) {
            if (is_string($bnLabel) && mb_strtolower($bnLabel) === mb_strtolower($trimmed)) {
                $trimmed = (string) $canonical;
                break;
            }
        }
        foreach (__('trust.division_names', [], 'bn') as $canonical => $bnLabel) {
            if (is_string($bnLabel) && mb_strtolower($bnLabel) === mb_strtolower($trimmed)) {
                $trimmed = (string) $canonical;
                break;
            }
        }

        $district = self::normalizeDistrict($trimmed);
        if ($district !== null) {
            $coord = self::districtCentroid($district);
            if ($coord !== null) {
                $division = self::divisionForDistrict($district);
                if ($division !== null) {
                    return [
                        'label' => $district,
                        'level' => 'district',
                        'division' => $division,
                        'district' => $district,
                        'lat' => $coord['lat'],
                        'lng' => $coord['lng'],
                    ];
                }
            }
        }

        $division = self::normalizeDivision($trimmed);
        if ($division !== null) {
            $coord = self::divisionCentroid($division);
            if ($coord !== null) {
                return [
                    'label' => $division,
                    'level' => 'division',
                    'division' => $division,
                    'district' => null,
                    'lat' => $coord['lat'],
                    'lng' => $coord['lng'],
                ];
            }
        }

        return null;
    }

    public static function divisionForDistrict(string $district): ?string
    {
        foreach (config('bangladesh.divisions', []) as $division => $districts) {
            if (in_array($district, $districts, true)) {
                return (string) $division;
            }
        }

        return null;
    }
}
