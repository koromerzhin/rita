<?php
namespace App\Tests\Unit\Widget\Connector;

use App\Settings\SettingsService;
use App\Widget\Connector\JellyfinConnector;
use Doctrine\DBAL\DriverManager;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

class JellyfinConnectorTest extends TestCase
{
    private function settings(string $url = 'http://jf:8096', ?string $key = 'jfkey'): SettingsService
    {
        $conn = DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true]);
        (new \App\Persistence\SchemaFactory())->createTables($conn);
        $box = new \App\Security\SecretBox(str_repeat('a', 32));
        $s = new SettingsService($conn, $box);
        $s->update(['jellyfinUrl' => $url]);
        if ($key !== null) {
            $s->setSecrets(['jellyfin_api_key' => $key]);
        }
        return $s;
    }

    public function testHeaderOnAllCalls(): void
    {
        $settings = $this->settings();
        $http = new MockHttpClient(function (string $method, string $url, array $options) {
            $headers = $options['headers'] ?? [];
            $joined = is_array($headers) ? implode("\n", array_map(fn ($v) => is_array($v) ? implode(',', $v) : (string) $v, $headers)) : '';
            // check via normalized options
            $this->assertStringContainsString('jfkey', json_encode($options));
            if (str_contains($url, '/System/Info')) {
                return new MockResponse(json_encode(['ServerName' => 'S', 'Version' => '10', 'OperatingSystem' => 'Linux']), ['http_code' => 200]);
            }
            if (str_contains($url, '/Items/Counts')) {
                return new MockResponse(json_encode(['MovieCount' => 1]), ['http_code' => 200]);
            }
            if (str_contains($url, '/Sessions')) {
                return new MockResponse(json_encode([]), ['http_code' => 200]);
            }
            if (str_contains($url, '/Items')) {
                return new MockResponse(json_encode(['Items' => []]), ['http_code' => 200]);
            }
            return new MockResponse('', ['http_code' => 404]);
        });

        $conn = new JellyfinConnector($http, $settings);
        $res = $conn->fetch();
        $this->assertTrue($res['configured']);
    }

    public function testFallbackUserIdOn400(): void
    {
        $settings = $this->settings();
        $http = new MockHttpClient(function (string $method, string $url) {
            if (str_contains($url, '/System/Info')) {
                return new MockResponse(json_encode(['ServerName' => 'S', 'Version' => '10', 'OperatingSystem' => 'Linux']), ['http_code' => 200]);
            }
            if (str_contains($url, '/Items/Counts')) {
                return new MockResponse(json_encode(['MovieCount' => 1]), ['http_code' => 200]);
            }
            if (str_contains($url, '/Sessions')) {
                return new MockResponse(json_encode([]), ['http_code' => 200]);
            }
            if (str_contains($url, '/Users/u1/Items')) {
                return new MockResponse(json_encode(['Items' => array_fill(0, 8, ['Id' => 'i', 'Name' => 'N', 'Type' => 'Movie', 'DateCreated' => '2026-12-29T10:00:00Z', 'ImageTags' => ['Primary' => 't']])]), ['http_code' => 200]);
            }
            if (preg_match('#/Users$#', $url)) {
                return new MockResponse(json_encode([['Id' => 'u1']]), ['http_code' => 200]);
            }
            if (str_contains($url, '/Items')) {
                return new MockResponse('', ['http_code' => 400]);
            }
            return new MockResponse('', ['http_code' => 404]);
        });

        $conn = new JellyfinConnector($http, $settings);
        $res = $conn->fetch();
        $this->assertCount(8, $res['recent']);
    }

    public function testSessionPlayingEpisode(): void
    {
        $settings = $this->settings();
        $http = new MockHttpClient(function (string $method, string $url) {
            if (str_contains($url, '/System/Info')) {
                return new MockResponse(json_encode(['ServerName' => 'S', 'Version' => '10', 'OperatingSystem' => 'Linux']), ['http_code' => 200]);
            }
            if (str_contains($url, '/Items/Counts')) {
                return new MockResponse(json_encode([]), ['http_code' => 200]);
            }
            if (str_contains($url, '/Sessions')) {
                return new MockResponse(json_encode([
                    ['UserName' => 'u', 'Client' => 'web', 'DeviceName' => 'd', 'PlayState' => ['IsPlaying' => true, 'PositionTicks' => 500000000], 'NowPlayingItem' => ['Type' => 'Episode', 'SeriesName' => 'Andor', 'Name' => 'Épisode 3', 'SeriesId' => 'ser1', 'RunTimeTicks' => 1000000000]],
                    ['UserName' => 'u2', 'Client' => 'web', 'DeviceName' => 'd2'],
                ]), ['http_code' => 200]);
            }
            if (str_contains($url, '/Items')) {
                return new MockResponse(json_encode(['Items' => []]), ['http_code' => 200]);
            }
            return new MockResponse('', ['http_code' => 404]);
        });

        $conn = new JellyfinConnector($http, $settings);
        $res = $conn->fetch();
        $this->assertCount(2, $res['sessions']);
        $s = $res['sessions'][0];
        $this->assertSame('playing', $s['playState']);
        $this->assertSame(50.0, $s['progressPercent']);
        $this->assertStringContainsString('Andor', $s['itemName']);
        $this->assertSame('ser1', $s['itemId']);
        $idle = $res['sessions'][1];
        $this->assertSame('idle', $idle['playState']);
        $this->assertSame('', $idle['itemName']);
        $this->assertSame(0, $idle['progressPercent']);
    }

    public function testSystemInfo401ThrowsWithoutSecret(): void
    {
        $settings = $this->settings();
        $http = new MockHttpClient(function (string $method, string $url) {
            if (str_contains($url, '/System/Info')) {
                return new MockResponse('', ['http_code' => 401]);
            }
            return new MockResponse(json_encode([]), ['http_code' => 200]);
        });
        $conn = new JellyfinConnector($http, $settings);
        try {
            $conn->fetch();
            $this->fail('Expected RuntimeException');
        } catch (\RuntimeException $e) {
            $this->assertStringNotContainsString('jfkey', $e->getMessage());
            $this->assertStringNotContainsString('X-Emby-Token', $e->getMessage());
        }
    }
}
