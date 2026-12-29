<?php
namespace App\Tests\Unit\Widget\Connector;

use App\Settings\SettingsService;
use App\Weather\WeatherCodes;
use App\Widget\Connector\WeatherConnector;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;
use PHPUnit\Framework\TestCase;

class WeatherConnectorTest extends TestCase
{
    public function testWeatherCodesBounds(): void
    {
        $this->assertSame('Bon', WeatherCodes::airQualityCategory(20));
        $this->assertSame('Moyen', WeatherCodes::airQualityCategory(21));
        $this->assertSame('Dégradé', WeatherCodes::airQualityCategory(41));
        $this->assertSame('Mauvais', WeatherCodes::airQualityCategory(61));
        $this->assertSame('Très mauvais', WeatherCodes::airQualityCategory(81));
        $this->assertSame('Extrêmement mauvais', WeatherCodes::airQualityCategory(101));
        $this->assertSame('Ciel dégagé', WeatherCodes::label(0));
        $this->assertSame('sun', WeatherCodes::icon(0));
        $this->assertSame('Brouillard', WeatherCodes::label(45));
        $this->assertSame('fog', WeatherCodes::icon(45));
        $this->assertSame('Pluie', WeatherCodes::label(61));
        $this->assertSame('rain', WeatherCodes::icon(61));
        $this->assertSame('Orage', WeatherCodes::label(95));
        $this->assertSame('storm', WeatherCodes::icon(95));
    }

    private function settings(): SettingsService
    {
        $conn = \Doctrine\DBAL\DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true]);
        (new \App\Persistence\SchemaFactory())->createTables($conn);
        $box = new \App\Security\SecretBox(str_repeat('a', 32));
        $s = new SettingsService($conn, $box);
        $s->update(['weatherCity' => ['name' => 'Paris', 'latitude' => 48.85, 'longitude' => 2.35, 'timezone' => 'Europe/Paris']]);
        return $s;
    }

    public function testFetchParsesForecastAndAirQuality(): void
    {
        $settings = $this->settings();
        $http = new MockHttpClient(function (string $method, string $url): MockResponse {
            if (str_contains($url, 'air-quality')) {
                return new MockResponse(json_encode([
                    'current' => ['european_aqi' => 35, 'pm2_5' => 12.3, 'pm10' => 18.0, 'ozone' => 40.0],
                ]), ['http_code' => 200]);
            }
            return new MockResponse(json_encode([
                'current' => ['temperature_2m' => 4.3, 'apparent_temperature' => 2.1, 'relative_humidity_2m' => 80, 'weather_code' => 2, 'wind_speed_10m' => 10.0, 'precipitation' => 0.0],
                'daily' => [
                    'time' => ['2026-12-29', '2026-12-30', '2026-12-31', '2027-01-01', '2027-01-02'],
                    'weather_code' => [2, 3, 61, 0, 95],
                    'temperature_2m_max' => [6.0, 7.0, 5.0, 8.0, 4.0],
                    'temperature_2m_min' => [1.0, 2.0, 0.0, 3.0, -1.0],
                    'precipitation_probability_max' => [10, 20, 80, 0, 50],
                    'sunrise' => ['2026-12-29T08:00', '2026-12-30T08:00', '2026-12-31T08:00', '2027-01-01T08:00', '2027-01-02T08:00'],
                    'sunset' => ['2026-12-29T17:00', '2026-12-30T17:00', '2026-12-31T17:00', '2027-01-01T17:00', '2027-01-02T17:00'],
                ],
            ]), ['http_code' => 200]);
        });
        $c = new WeatherConnector($http, $settings);
        $r = $c->fetch();
        $this->assertSame('Partiellement nuageux', $r['current']['weatherLabel']);
        $this->assertSame('cloud-sun', $r['current']['weatherIcon']);
        $this->assertSame(35.0, $r['airQuality']['europeanAqi']);
        $this->assertSame('Moyen', $r['airQuality']['category']);
        $this->assertCount(5, $r['daily']);
    }

    public function testAirQualityFailureKeepsWeather(): void
    {
        $settings = $this->settings();
        $http = new MockHttpClient(function (string $method, string $url): MockResponse {
            if (str_contains($url, 'air-quality')) {
                return new MockResponse('', ['http_code' => 500]);
            }
            return new MockResponse(json_encode([
                'current' => ['temperature_2m' => 4.3, 'apparent_temperature' => 2.1, 'relative_humidity_2m' => 80, 'weather_code' => 2, 'wind_speed_10m' => 10.0, 'precipitation' => 0.0],
                'daily' => ['time' => ['2026-12-29'], 'weather_code' => [2], 'temperature_2m_max' => [6.0], 'temperature_2m_min' => [1.0], 'precipitation_probability_max' => [10], 'sunrise' => ['2026-12-29T08:00'], 'sunset' => ['2026-12-29T17:00']],
            ]), ['http_code' => 200]);
        });
        $c = new WeatherConnector($http, $settings);
        $r = $c->fetch();
        $this->assertNull($r['airQuality']);
        $this->assertNotNull($r['current']);
    }
}
