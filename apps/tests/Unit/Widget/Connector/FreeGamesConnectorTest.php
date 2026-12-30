<?php
namespace App\Tests\Unit\Widget\Connector;

use App\Widget\Connector\FreeGamesConnector;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

class FreeGamesConnectorTest extends TestCase
{
    private function gamerPowerItems(int $n = 15): array
    {
        $items = [];
        for ($i = 0; $i < $n; $i++) {
            $items[] = [
                'id' => $i + 1,
                'title' => 'Game ' . ($i + 1),
                'worth' => '$10.00',
                'thumbnail' => 't.jpg',
                'description' => '<p>Test</p>',
                'platforms' => 'PC',
                'end_date' => '2027-01-01',
                'open_giveaway_url' => 'https://www.gamerpower.com/giveaway/' . ($i + 1),
            ];
        }
        $items[0]['worth'] = 'N/A';
        return $items;
    }

    public function testUserAgentHeaderOnCheapShark(): void
    {
        $uaFound = false;
        $http = new MockHttpClient(function (string $method, string $url, array $options) use (&$uaFound) {
            if (str_contains($url, 'cheapshark.com')) {
                $headers = $options['headers'] ?? [];
                foreach ($headers as $h) {
                    if (is_string($h) && stripos($h, 'User-Agent:') === 0) {
                        $val = trim(substr($h, strlen('User-Agent:')));
                        if ($val === 'Rita/1.0 (https://github.com/koromerzhin/rita)') {
                            $uaFound = true;
                        }
                    }
                    if (is_array($h)) {
                        foreach ($h as $k => $v) {
                            if (stripos((string) $k, 'user-agent') !== false && trim((string) $v) === 'Rita/1.0 (https://github.com/koromerzhin/rita)') {
                                $uaFound = true;
                            }
                        }
                    }
                }
                return new MockResponse(json_encode([['dealID' => 'd1', 'title' => 'Deal', 'salePrice' => '4.99', 'normalPrice' => '19.99', 'savings' => '75', 'steamAppID' => '12345', 'thumb' => 't.jpg', 'metacriticScore' => '80', 'steamRatingText' => 'Very Positive']]), ['http_code' => 200]);
            }
            return new MockResponse(json_encode($this->gamerPowerItems()), ['http_code' => 200]);
        });
        $conn = new FreeGamesConnector($http);
        $res = $conn->fetch();
        $this->assertTrue($uaFound, 'User-Agent header missing or wrong');
        $this->assertCount(12, $res['giveaways']);
        $this->assertCount(1, $res['deals']);
    }

    public function testGamerPowerLimitsTo12AndStripsHtml(): void
    {
        $http = new MockHttpClient(function (string $method, string $url) {
            if (str_contains($url, 'gamerpower.com')) {
                return new MockResponse(json_encode($this->gamerPowerItems()), ['http_code' => 200]);
            }
            return new MockResponse(json_encode([]), ['http_code' => 200]);
        });
        $conn = new FreeGamesConnector($http);
        $res = $conn->fetch();
        $this->assertCount(12, $res['giveaways']);
        $this->assertStringNotContainsString('<p>', $res['giveaways'][0]['description']);
    }

    public function testCheapSharkFiltersZeroSteamAppId(): void
    {
        $http = new MockHttpClient(function (string $method, string $url) {
            if (str_contains($url, 'gamerpower.com')) {
                return new MockResponse(json_encode([]), ['http_code' => 200]);
            }
            return new MockResponse(json_encode([
                ['dealID' => 'd1', 'title' => 'A', 'salePrice' => '4.99', 'normalPrice' => '19.99', 'savings' => '75', 'steamAppID' => '12345', 'thumb' => 't.jpg', 'metacriticScore' => '80', 'steamRatingText' => 'VP'],
                ['dealID' => 'd2', 'title' => 'B', 'salePrice' => '1.99', 'normalPrice' => '9.99', 'savings' => '80', 'steamAppID' => '0', 'thumb' => 't.jpg'],
                ['dealID' => 'd3', 'title' => 'C', 'salePrice' => '2.99', 'normalPrice' => '14.99', 'savings' => '80', 'steamAppID' => '999', 'thumb' => 't.jpg'],
            ]), ['http_code' => 200]);
        });
        $conn = new FreeGamesConnector($http);
        $res = $conn->fetch();
        $this->assertCount(2, $res['deals']);
        $this->assertSame('https://store.steampowered.com/app/12345/', $res['deals'][0]['steamUrl']);
        $this->assertIsInt($res['deals'][0]['savingsPercent']);
        $this->assertStringStartsWith('https://www.cheapshark.com/redirect?dealID=', $res['deals'][0]['dealUrl']);
    }

    public function testCheapSharkErrorObjectPartial(): void
    {
        $http = new MockHttpClient(function (string $method, string $url) {
            if (str_contains($url, 'gamerpower.com')) {
                return new MockResponse(json_encode($this->gamerPowerItems(12)), ['http_code' => 200]);
            }
            return new MockResponse(json_encode(['error' => 'Missing or generic User-Agent header detected. Please identify your client with a descriptive User-Agent']), ['http_code' => 200]);
        });
        $conn = new FreeGamesConnector($http);
        $res = $conn->fetch();
        $this->assertCount(12, $res['giveaways']);
        $this->assertSame([], $res['deals']);
        $this->assertStringContainsString('CheapShark', $res['_partialError']);
    }

    public function testGamerPower500Partial(): void
    {
        $http = new MockHttpClient(function (string $method, string $url) {
            if (str_contains($url, 'gamerpower.com')) {
                return new MockResponse('', ['http_code' => 500]);
            }
            return new MockResponse(json_encode([['dealID' => 'd1', 'title' => 'A', 'salePrice' => '4.99', 'normalPrice' => '19.99', 'savings' => '75', 'steamAppID' => '12345', 'thumb' => 't.jpg']]), ['http_code' => 200]);
        });
        $conn = new FreeGamesConnector($http);
        $res = $conn->fetch();
        $this->assertSame([], $res['giveaways']);
        $this->assertCount(1, $res['deals']);
        $this->assertStringContainsString('GamerPower', $res['_partialError']);
    }

    public function testBothFailThrows(): void
    {
        $http = new MockHttpClient(function (string $method, string $url) {
            return new MockResponse('', ['http_code' => 500]);
        });
        $conn = new FreeGamesConnector($http);
        $this->expectException(\RuntimeException::class);
        $conn->fetch();
    }
}
