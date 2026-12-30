<?php
namespace App\Tests\Unit\Widget\Connector;

use App\Google\GoogleAuthException;
use App\Google\GoogleTokenProvider;
use App\Widget\Connector\CalendarConnector;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;
use PHPUnit\Framework\TestCase;

class CalendarConnectorTest extends TestCase
{
    private string $cacheFile;

    protected function setUp(): void
    {
        $this->cacheFile = sys_get_temp_dir() . '/rita_holidays_' . uniqid() . '.json';
    }

    protected function tearDown(): void
    {
        if (is_file($this->cacheFile)) {
            @unlink($this->cacheFile);
        }
    }

    public function testNotConnectedReturnsHolidaysAndNoEvents(): void
    {
        $today = (new \DateTimeImmutable('now', new \DateTimeZone('Europe/Paris')))->format('Y-m-d');
        $tomorrow = (new \DateTimeImmutable('now', new \DateTimeZone('Europe/Paris')))->modify('+1 day')->format('Y-m-d');
        $google = $this->createStub(GoogleTokenProvider::class);
        $google->method('isConnected')->willReturn(false);
        $http = new MockHttpClient(function (string $method, string $url) use ($today, $tomorrow): MockResponse {
            return new MockResponse(json_encode([
                ['date' => $today, 'localName' => 'Ferié Aujourd\'hui'],
                ['date' => $tomorrow, 'localName' => 'Ferié Demain'],
            ]), ['http_code' => 200]);
        });
        $c = new CalendarConnector($google, $http, $this->cacheFile);
        $r = $c->fetch();
        $this->assertFalse($r['googleConnected']);
        $this->assertSame([], $r['events']);
        $this->assertSame('Ferié Aujourd\'hui', $r['holidaysToday'][0]['localName']);
        $this->assertSame(1, $r['nextHoliday']['daysUntil']);
    }

    public function testNagerCachedOnSecondCall(): void
    {
        $google = $this->createStub(GoogleTokenProvider::class);
        $google->method('isConnected')->willReturn(false);
        $calls = 0;
        $http = new MockHttpClient(function () use (&$calls): MockResponse {
            $calls++;
            return new MockResponse(json_encode([['date' => '2099-01-01', 'localName' => 'X']]), ['http_code' => 200]);
        });
        $c = new CalendarConnector($google, $http, $this->cacheFile);
        $c->fetch();
        $first = $calls;
        $c->fetch();
        $this->assertSame($first, $calls);
    }

    public function testConnectedParsesEventAndStripsHtml(): void
    {
        $today = (new \DateTimeImmutable('now', new \DateTimeZone('Europe/Paris')))->format('Y-m-d');
        $google = $this->createStub(GoogleTokenProvider::class);
        $google->method('getAccounts')->willReturn([['email' => 'moi@example.fr', 'connected' => true, 'refreshToken' => 'r', 'accessToken' => 'tok', 'expiresAt' => time() + 3600]]);
        $google->method('isConnected')->willReturn(true);
        $google->method('getValidAccessToken')->willReturn('tok');
        $google->method('authenticatedGetForAccount')->willReturn([
            'items' => [[
                'summary' => 'Point equipe',
                'location' => 'Visio',
                'htmlLink' => 'https://calendar.google.com/e',
                'description' => '<p>Coucou</p>',
                'start' => ['dateTime' => $today . 'T10:00:00+01:00'],
                'end' => ['dateTime' => $today . 'T11:00:00+01:00'],
            ]],
        ]);
        $http = new MockHttpClient(function (): MockResponse {
            return new MockResponse(json_encode([['date' => '2099-01-01', 'localName' => 'X']]), ['http_code' => 200]);
        });
        $c = new CalendarConnector($google, $http, $this->cacheFile);
        $r = $c->fetch();
        $this->assertTrue($r['googleConnected']);
        $this->assertCount(1, $r['events']);
        $this->assertSame('Point equipe', $r['events'][0]['summary']);
        $this->assertSame('Coucou', $r['events'][0]['description']);
        $this->assertFalse($r['events'][0]['allDay']);
    }

    public function testCalendarAuthFailureKeepsHolidays(): void
    {
        $google = $this->createStub(GoogleTokenProvider::class);
        $google->method('getAccounts')->willReturn([['email' => 'moi@example.fr', 'connected' => true, 'refreshToken' => 'r', 'accessToken' => 'tok', 'expiresAt' => time() + 3600]]);
        $google->method('isConnected')->willReturn(true);
        $google->method('getValidAccessToken')->willReturn('tok');
        $google->method('authenticatedGetForAccount')->willThrowException(new GoogleAuthException('Session Google expiree'));
        $http = new MockHttpClient(function (): MockResponse {
            return new MockResponse(json_encode([['date' => '2099-01-01', 'localName' => 'X']]), ['http_code' => 200]);
        });
        $c = new CalendarConnector($google, $http, $this->cacheFile);
        $r = $c->fetch();
        $this->assertFalse($r['googleConnected']);
        $this->assertSame([], $r['events']);
        $this->assertArrayHasKey('_partialError', $r);
    }
}
