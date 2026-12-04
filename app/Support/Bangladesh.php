<?php

namespace App\Support;

class Bangladesh
{
    /**
     * @return list<string>
     */
    public static function divisions(): array
    {
        return array_keys(config('bangladesh.divisions'));
    }

    /**
     * @return list<string>
     */
    public static function districts(?string $division = null): array
    {
        $map = config('bangladesh.divisions');

        if ($division !== null) {
            return $map[$division] ?? [];
        }

        $all = array_merge(...array_values($map));
        sort($all);

        return $all;
    }

    public static function districtBelongsTo(string $district, string $division): bool
    {
        return in_array($district, self::districts($division), true);
    }
}
