<?php

namespace App\Support;

class CoordinateFormatter
{
    public static function toDms(float $decimal, bool $isLatitude): string
    {
        $hemisphere = $isLatitude
            ? ($decimal >= 0 ? 'N' : 'S')
            : ($decimal >= 0 ? 'E' : 'W');

        $absolute = abs($decimal);
        $degrees = (int) floor($absolute);
        $minutesTotal = ($absolute - $degrees) * 60;
        $minutes = (int) floor($minutesTotal);
        $seconds = ($minutesTotal - $minutes) * 60;

        return sprintf('%d°%02d\'%05.2f"%s', $degrees, $minutes, $seconds, $hemisphere);
    }

    /**
     * @return array{latitude: ?string, longitude: ?string}
     */
    public static function pair(?float $latitude, ?float $longitude): array
    {
        return [
            'latitude' => $latitude !== null ? self::toDms($latitude, true) : null,
            'longitude' => $longitude !== null ? self::toDms($longitude, false) : null,
        ];
    }

    public static function display(?float $latitude, ?float $longitude): ?string
    {
        if ($latitude === null || $longitude === null) {
            return null;
        }

        $pair = self::pair($latitude, $longitude);

        return trim(($pair['latitude'] ?? '') . ' ' . ($pair['longitude'] ?? ''));
    }
}
