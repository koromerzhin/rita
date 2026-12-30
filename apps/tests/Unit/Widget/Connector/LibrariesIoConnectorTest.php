<?php
namespace App\Tests\Unit\Widget\Connector;

use App\Settings\SettingsService;
use App\Widget\Connector\LibrariesIoConnector;
use App\Widget\WidgetCacheStore;
use Doctrine\DBAL\DriverManager;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

class LibrariesIoConnectorTest extends TestCase
{
    private function settings(array $packages = [], ?string $key = 'libraries-secret-key'): SettingsService
    {
        $conn = DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true]);
        (new \App\Persistence\SchemaFactory())->createTables($conn);
        $box = new \App\Security\SecretBox(str_repeat('a', 32));
        $s = new SettingsService($conn, $box);
        if ($key !== null) {
            $s->setSecrets(['librariesio_api_key' => $key]);
        }
        $s->update(['trackedPackages' => $packages]);
        return $s;
    }

    public function testEncodingNoPercent2F(): void
    {
        $settings = $this->settings([['platform' => 'packagist', 'name' => 'symfony/framework-bundle']]);
        $http = new MockHttpClient(function (string $method, string $url) {
            $this->assertStringContainsString('/api/packagist/symfony/framework-bundle?', $url);
            $this->assertStringNotContainsString('%2F', $url);
            return new MockResponse(json_encode(['latest_release_number' => '6.4.0', 'stars' => 5]), ['http_code' => 200, 'response_headers' => ['x-ratelimit-remaining' => '10']]);
        });
        $cache = $this->createStub(WidgetCacheStore::class);
        $cache->method('find')->willReturn(null);
        $conn = new LibrariesIoConnector($http, $settings, $cache);
        $res = $conn->fetch();
        $this->assertCount(1, $res['packages']);
    }

    public function testEncodingScopedNpm(): void
    {
        $settings = $this->settings([['platform' => 'npm', 'name' => '@vue/runtime-core']]);
        $http = new MockHttpClient(function (string $method, string $url) {
            $decoded = rawurldecode($url);
            $this->assertStringStartsWith('https://libraries.io/api/npm/@vue/runtime-core', $decoded);
            return new MockResponse(json_encode(['latest_release_number' => '3.4.0']), ['http_code' => 200, 'response_headers' => ['x-ratelimit-remaining' => '10']]);
        });
        $cache = $this->createStub(WidgetCacheStore::class);
        $cache->method('find')->willReturn(null);
        $conn = new LibrariesIoConnector($http, $settings, $cache);
        $conn->fetch();
        $this->assertTrue(true);
    }

    public function testChangedSinceLastCheck(): void
    {
        $settings = $this->settings([
            ['platform' => 'npm', 'name' => 'vue'],
            ['platform' => 'npm', 'name' => 'react'],
        ]);
        $cache = $this->createStub(WidgetCacheStore::class);
        $cache->method('find')->willReturn(['payload' => ['packages' => [
            ['platform' => 'npm', 'name' => 'vue', 'latestVersion' => '6.0.0'],
            ['platform' => 'npm', 'name' => 'react', 'latestVersion' => '18.0.0'],
        ]]]);
        $http = new MockHttpClient(function (string $method, string $url) {
            if (str_contains($url, '/vue')) {
                return new MockResponse(json_encode(['latest_release_number' => '6.1.0']), ['http_code' => 200, 'response_headers' => ['x-ratelimit-remaining' => '10']]);
            }
            return new MockResponse(json_encode(['latest_release_number' => '18.0.0']), ['http_code' => 200, 'response_headers' => ['x-ratelimit-remaining' => '10']]);
        });
        $conn = new LibrariesIoConnector($http, $settings, $cache);
        $res = $conn->fetch();
        $byName = [];
        foreach ($res['packages'] as $p) {
            $byName[$p['name']] = $p;
        }
        $this->assertTrue($byName['vue']['changedSinceLastCheck']);
        $this->assertFalse($byName['react']['changedSinceLastCheck']);
    }

    public function testRateLimitStopsEarly(): void
    {
        $settings = $this->settings([
            ['platform' => 'npm', 'name' => 'a'],
            ['platform' => 'npm', 'name' => 'b'],
            ['platform' => 'npm', 'name' => 'c'],
            ['platform' => 'npm', 'name' => 'd'],
            ['platform' => 'npm', 'name' => 'e'],
        ]);
        $cache = $this->createStub(WidgetCacheStore::class);
        $cache->method('find')->willReturn(['payload' => ['packages' => [
            ['platform' => 'npm', 'name' => 'c', 'latestVersion' => '1.0.0'],
            ['platform' => 'npm', 'name' => 'd', 'latestVersion' => '2.0.0'],
            ['platform' => 'npm', 'name' => 'e', 'latestVersion' => '3.0.0'],
        ]]]);
        $calls = 0;
        $http = new MockHttpClient(function (string $method, string $url) use (&$calls) {
            ++$calls;
            if ($calls === 2) {
                return new MockResponse(json_encode(['latest_release_number' => '1.0.0']), ['http_code' => 200, 'response_headers' => ['x-ratelimit-remaining' => '2', 'x-ratelimit-reset' => (string) (time() + 600)]]);
            }
            return new MockResponse(json_encode(['latest_release_number' => '1.0.0']), ['http_code' => 200, 'response_headers' => ['x-ratelimit-remaining' => '10']]);
        });
        $conn = new LibrariesIoConnector($http, $settings, $cache);
        $res = $conn->fetch();
        $this->assertSame(2, $calls);
        $this->assertTrue($res['stoppedByRateLimit']);
        $this->assertStringContainsString('Quota Libraries.io atteint', $res['_partialError']);
        $json = json_encode($res);
        $this->assertStringNotContainsString('libraries-secret-key', $json);
        $this->assertStringNotContainsString('api_key', $json);
    }

    public function test401ThrowsWithoutSecretOrUrl(): void
    {
        $settings = $this->settings([['platform' => 'npm', 'name' => 'vue']]);
        $cache = $this->createStub(WidgetCacheStore::class);
        $cache->method('find')->willReturn(null);
        $http = new MockHttpClient(function () {
            return new MockResponse('', ['http_code' => 401]);
        });
        $conn = new LibrariesIoConnector($http, $settings, $cache);
        try {
            $conn->fetch();
            $this->fail('Expected RuntimeException');
        } catch (\RuntimeException $e) {
            $this->assertStringNotContainsString('api_key', $e->getMessage());
            $this->assertStringNotContainsString('libraries-secret-key', $e->getMessage());
        }
    }

    public function testEmptyTrackedPackagesNoRequest(): void
    {
        $settings = $this->settings([]);
        $cache = $this->createStub(WidgetCacheStore::class);
        $cache->method('find')->willReturn(null);
        $calls = 0;
        $http = new MockHttpClient(function () use (&$calls) {
            ++$calls;
            return new MockResponse('{}', ['http_code' => 200]);
        });
        $conn = new LibrariesIoConnector($http, $settings, $cache);
        $res = $conn->fetch();
        $this->assertSame(0, $calls);
        $this->assertSame([], $res['packages']);
    }
}
