<?php
namespace App\Widget\Connector;

use App\Settings\SettingsService;
use App\Weather\WeatherCodes;
use Symfony\Contracts\HttpClient\HttpClientInterface;

class WeatherConnector implements \App\Widget\WidgetConnectorInterface
{
    public function __construct(private HttpClientInterface $httpClient, private SettingsService $settings) {}

    public static function widgetId(): string { return 'weather'; }

    public function fetch(): array
    {
        $cfg = $this->settings->getConfig();
        $cities = is_array($cfg['weatherCities'] ?? null) && $cfg['weatherCities'] !== []
            ? $cfg['weatherCities']
            : [($cfg['weatherCity'] ?? ['name' => 'Paris', 'latitude' => 48.8566, 'longitude' => 2.3522, 'timezone' => 'Europe/Paris'])];

        $results = [];
        foreach ($cities as $city) {
            $results[] = $this->fetchCity($city);
        }

        // Backward compatibility: expose first city at top level
        $first = $results[0] ?? [];
        $out = $first;
        $out['cities'] = $results;
        return $out;
    }

    private function fetchCity(array $city): array
    {
        $tz = $city['timezone'] ?? 'Europe/Paris';
        $lat = $city['latitude'];
        $lon = $city['longitude'];

        $forecastResponse = $this->httpClient->request('GET', 'https://api.open-meteo.com/v1/forecast', [
            'query' => [
                'latitude' => $lat,
                'longitude' => $lon,
                'current' => 'temperature_2m,apparent_temperature,relative_humidity_2m,weather_code,wind_speed_10m,precipitation',
                'daily' => 'weather_code,temperature_2m_max,temperature_2m_min,precipitation_probability_max,sunrise,sunset',
                'timezone' => $tz,
                'forecast_days' => 5,
            ],
        ]);
        $airResponse = $this->httpClient->request('GET', 'https://air-quality-api.open-meteo.com/v1/air-quality', [
            'query' => [
                'latitude' => $lat,
                'longitude' => $lon,
                'current' => 'european_aqi,pm2_5,pm10,ozone',
                'timezone' => $tz,
                'forecast_days' => 1,
            ],
        ]);

        try {
            if ($forecastResponse->getStatusCode() >= 400) {
                throw new \RuntimeException('Météo indisponible');
            }
            $forecast = $forecastResponse->toArray(false);
        } catch (\Throwable $e) {
            throw new \RuntimeException('Météo indisponible: ' . $e->getMessage(), 0, $e);
        }

        $airQuality = null;
        try {
            if ($airResponse->getStatusCode() < 400) {
                $air = $airResponse->toArray(false);
                $cur = $air['current'] ?? [];
                $eaqi = isset($cur['european_aqi']) ? (float) $cur['european_aqi'] : null;
                $airQuality = [
                    'europeanAqi' => $eaqi,
                    'category' => WeatherCodes::airQualityCategory($eaqi),
                    'pm25' => isset($cur['pm2_5']) ? (float) $cur['pm2_5'] : null,
                    'pm10' => isset($cur['pm10']) ? (float) $cur['pm10'] : null,
                    'ozone' => isset($cur['ozone']) ? (float) $cur['ozone'] : null,
                ];
            }
        } catch (\Throwable) {
            $airQuality = null;
        }

        $cur = $forecast['current'] ?? [];
        $code = (int) ($cur['weather_code'] ?? -1);
        $current = [
            'temperature' => isset($cur['temperature_2m']) ? (float) $cur['temperature_2m'] : null,
            'apparentTemperature' => isset($cur['apparent_temperature']) ? (float) $cur['apparent_temperature'] : null,
            'humidity' => isset($cur['relative_humidity_2m']) ? (float) $cur['relative_humidity_2m'] : null,
            'weatherCode' => $code,
            'weatherLabel' => WeatherCodes::label($code),
            'weatherIcon' => WeatherCodes::icon($code),
            'windSpeed' => isset($cur['wind_speed_10m']) ? (float) $cur['wind_speed_10m'] : null,
            'precipitation' => isset($cur['precipitation']) ? (float) $cur['precipitation'] : null,
        ];

        $daily = [];
        $d = $forecast['daily'] ?? [];
        $times = $d['time'] ?? [];
        foreach ($times as $i => $date) {
            $wcode = (int) ($d['weather_code'][$i] ?? -1);
            $daily[] = [
                'date' => $date,
                'weatherCode' => $wcode,
                'weatherLabel' => WeatherCodes::label($wcode),
                'weatherIcon' => WeatherCodes::icon($wcode),
                'min' => isset($d['temperature_2m_min'][$i]) ? (float) $d['temperature_2m_min'][$i] : null,
                'max' => isset($d['temperature_2m_max'][$i]) ? (float) $d['temperature_2m_max'][$i] : null,
                'precipitationProbability' => $d['precipitation_probability_max'][$i] ?? null,
                'sunriseIso' => isset($d['sunrise'][$i]) ? (new \DateTimeImmutable($d['sunrise'][$i]))->format(\DATE_ATOM) : null,
                'sunsetIso' => isset($d['sunset'][$i]) ? (new \DateTimeImmutable($d['sunset'][$i]))->format(\DATE_ATOM) : null,
            ];
        }

        return [
            'city' => [
                'name' => $city['name'] ?? null,
                'admin1' => $city['admin1'] ?? null,
                'latitude' => $lat,
                'longitude' => $lon,
                'timezone' => $tz,
            ],
            'current' => $current,
            'airQuality' => $airQuality,
            'daily' => $daily,
        ];
    }
}
