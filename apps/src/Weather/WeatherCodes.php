<?php
namespace App\Weather;

class WeatherCodes
{
    public static function label(int $code): string
    {
        return match (true) {
            $code === 0 => 'Ciel dégagé',
            in_array($code, [1], true) => 'Peu nuageux',
            in_array($code, [2], true) => 'Partiellement nuageux',
            $code === 3 => 'Couvert',
            in_array($code, [45, 48], true) => 'Brouillard',
            in_array($code, [51, 53, 55, 56, 57], true) => 'Bruine',
            in_array($code, [61, 63, 65, 66, 67], true) => 'Pluie',
            in_array($code, [71, 73, 75, 77], true) => 'Neige',
            in_array($code, [80, 81, 82], true) => 'Averses',
            in_array($code, [85, 86], true) => 'Averses de neige',
            in_array($code, [95, 96, 99], true) => 'Orage',
            default => 'Indéterminé',
        };
    }

    public static function icon(int $code): string
    {
        return match (true) {
            $code === 0 => 'sun',
            in_array($code, [1, 2], true) => 'cloud-sun',
            $code === 3 => 'cloud',
            in_array($code, [45, 48], true) => 'fog',
            in_array($code, [51, 53, 55, 56, 57], true) => 'drizzle',
            in_array($code, [61, 63, 65, 66, 67, 80, 81, 82], true) => 'rain',
            in_array($code, [71, 73, 75, 77, 85, 86], true) => 'snow',
            in_array($code, [95, 96, 99], true) => 'storm',
            default => 'cloud',
        };
    }

    public static function airQualityCategory(?float $eaqi): ?string
    {
        if ($eaqi === null) {
            return null;
        }
        return match (true) {
            $eaqi <= 20 => 'Bon',
            $eaqi <= 40 => 'Moyen',
            $eaqi <= 60 => 'Dégradé',
            $eaqi <= 80 => 'Mauvais',
            $eaqi <= 100 => 'Très mauvais',
            default => 'Extrêmement mauvais',
        };
    }
}
