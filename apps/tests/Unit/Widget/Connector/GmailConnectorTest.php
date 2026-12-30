<?php
namespace App\Tests\Unit\Widget\Connector;

use App\Google\GoogleTokenProvider;
use App\Widget\Connector\GmailConnector;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;
use PHPUnit\Framework\TestCase;

class GmailConnectorTest extends TestCase
{
    public function testNotConnectedReturnsEmpty(): void
    {
        $google = $this->createStub(GoogleTokenProvider::class);
        $google->method('getAccounts')->willReturn([]);
        $google->method('isConnected')->willReturn(false);
        $google->method('getValidAccessToken')->willReturn(null);
        $http = new MockHttpClient(function () { return new MockResponse('', ['http_code' => 500]); });
        $c = new GmailConnector($google, $http);
        $r = $c->fetch();
        $this->assertFalse($r['connected']);
        $this->assertSame([], $r['messages']);
        $this->assertSame(0, $r['unreadShown']);
        $this->assertSame(0, $http->getRequestsCount());
    }

    public function testConnectedParsesMessagesAndIgnores404(): void
    {
        $google = $this->createStub(GoogleTokenProvider::class);
        $google->method('getAccounts')->willReturn([['email' => 'moi@example.fr', 'connected' => true, 'refreshToken' => 'r', 'accessToken' => 'tok', 'expiresAt' => time() + 3600]]);
        $google->method('isConnected')->willReturn(true);
        $google->method('getValidAccessToken')->willReturn('tok');
        $google->method('authenticatedGetForAccount')->willReturn([
            'messages' => [
                ['id' => 'm1', 'threadId' => 't1'],
                ['id' => 'm2', 'threadId' => 't2'],
                ['id' => 'm3', 'threadId' => 't3'],
            ],
        ]);
        $http = new MockHttpClient(function (string $method, string $url): MockResponse {
            if (str_contains($url, '/messages/m1')) {
                return new MockResponse(json_encode([
                    'id' => 'm1', 'threadId' => 't1',
                    'payload' => ['headers' => [
                        ['name' => 'From', 'value' => 'Alice <alice@ex.fr>'],
                        ['name' => 'Subject', 'value' => 'Bonjour'],
                        ['name' => 'Date', 'value' => 'Tue, 29 Dec 2026 08:00:00 +0100'],
                    ]],
                    'snippet' => 'snip',
                ]), ['http_code' => 200]);
            }
            if (str_contains($url, '/messages/m2')) {
                return new MockResponse('', ['http_code' => 404]);
            }
            if (str_contains($url, '/messages/m3')) {
                return new MockResponse(json_encode([
                    'id' => 'm3', 'threadId' => 't3',
                    'payload' => ['headers' => [
                        ['name' => 'From', 'value' => 'Bob <bob@ex.fr>'],
                        ['name' => 'Subject', 'value' => 'Re: Rita'],
                    ]],
                    'snippet' => 'snip3',
                ]), ['http_code' => 200]);
            }
            // list
            return new MockResponse(json_encode([
                'messages' => [
                    ['id' => 'm1', 'threadId' => 't1'],
                    ['id' => 'm2', 'threadId' => 't2'],
                    ['id' => 'm3', 'threadId' => 't3'],
                ],
            ]), ['http_code' => 200]);
        });
        $c = new GmailConnector($google, $http);
        $r = $c->fetch();
        $this->assertTrue($r['connected']);
        $this->assertSame(2, $r['unreadShown']);
        $this->assertCount(2, $r['messages']);
        $this->assertSame('Alice', $r['messages'][0]['fromName']);
        $this->assertSame('alice@ex.fr', $r['messages'][0]['fromEmail']);
        $this->assertSame('Bonjour', $r['messages'][0]['subject']);
        $this->assertSame('https://mail.google.com/mail/u/0/#inbox/t1', $r['messages'][0]['url']);
    }
}
