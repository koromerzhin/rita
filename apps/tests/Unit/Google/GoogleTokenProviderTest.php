<?php

declare(strict_types=1);

namespace App\Tests\Unit\Google;

use App\Google\GoogleAuthException;
use App\Google\GoogleTokenProvider;
use App\Persistence\SchemaFactory;
use App\Security\SecretBox;
use App\Settings\SettingsService;
use Doctrine\DBAL\DriverManager;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

final class GoogleTokenProviderTest extends TestCase
{
    private SettingsService $settings;

    protected function setUp(): void
    {
        $conn = DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true]);
        SchemaFactory::createTables($conn);
        $this->settings = new SettingsService($conn, new SecretBox('test-app-secret'));
        $this->settings->setSecrets([
            'google_client_id' => 'cid',
            'google_client_secret' => 'csecret',
        ]);
    }

    public function testRefreshConserveLeRefreshToken(): void
    {
        $this->settings->setSecrets([
            'google_refresh_token' => 'r-old',
            'google_access_token' => 'expired',
            'google_token_expires_at' => '100',
        ]);
        $client = new MockHttpClient(function (string $method, string $url, array $options) {
            self::assertSame('POST', $method);
            self::assertStringContainsString('oauth2.googleapis.com/token', $url);
            self::assertStringContainsString('grant_type=refresh_token', $options['body']);
            self::assertStringContainsString('refresh_token=r-old', $options['body']);
            return new MockResponse(json_encode(['access_token' => 'ya29.new', 'expires_in' => 3600]), ['http_code' => 200]);
        });

        $provider = new GoogleTokenProvider($client, $this->settings);
        self::assertSame('ya29.new', $provider->getValidAccessToken());
        self::assertSame('r-old', $this->settings->getSecret('google_refresh_token'));
        self::assertSame('ya29.new', $this->settings->getSecret('google_access_token'));
    }

    public function testInvalidGrantEffaceTokensEtLeveMessageReconnect(): void
    {
        $this->settings->setSecrets([
            'google_refresh_token' => 'r-old',
            'google_access_token' => 'expired',
            'google_token_expires_at' => '100',
        ]);
        $client = new MockHttpClient(fn () => new MockResponse(json_encode(['error' => 'invalid_grant']), ['http_code' => 400]));

        $provider = new GoogleTokenProvider($client, $this->settings);
        try {
            $provider->getValidAccessToken();
            self::fail('GoogleAuthException attendue');
        } catch (GoogleAuthException $e) {
            self::assertMatchesRegularExpression('/reconnectez/i', $e->getMessage());
        }
        self::assertNull($this->settings->getSecret('google_refresh_token'));
        self::assertFalse($provider->isConnected());
    }

    public function testNonConnecteRetourneNullSansAppelHttp(): void
    {
        $client = new MockHttpClient(fn () => new MockResponse('{}'));
        $provider = new GoogleTokenProvider($client, $this->settings);
        self::assertNull($provider->getValidAccessToken());
        self::assertSame(0, $client->getRequestsCount());
    }

    public function testExchangeCodeSansNouveauRefreshConserveAncien(): void
    {
        $this->settings->setSecrets(['google_refresh_token' => 'r-ancien']);
        $client = new MockHttpClient(function (string $method, string $url) {
            if (str_contains($url, 'oauth2.googleapis.com/token')) {
                return new MockResponse(json_encode(['access_token' => 'acc1', 'expires_in' => 3600]), ['http_code' => 200]);
            }
            if (str_contains($url, 'gmail.googleapis.com/gmail/v1/users/me/profile')) {
                return new MockResponse(json_encode(['emailAddress' => 'moi@example.fr']), ['http_code' => 200]);
            }
            self::fail('URL inattendue: ' . $url);
        });

        $provider = new GoogleTokenProvider($client, $this->settings);
        $provider->exchangeCode('code123');
        self::assertSame('r-ancien', $this->settings->getSecret('google_refresh_token'));
        self::assertSame('moi@example.fr', $this->settings->getConfig()['googleEmail']);
    }

    public function testBuildAuthUrlParametres(): void
    {
        $client = new MockHttpClient(fn () => new MockResponse('{}'));
        $provider = new GoogleTokenProvider($client, $this->settings);
        $url = $provider->buildAuthUrl('st4te');
        self::assertStringStartsWith('https://accounts.google.com/o/oauth2/v2/auth?', $url);
        $query = [];
        parse_str(parse_url($url, PHP_URL_QUERY), $query);
        self::assertSame('https://rita.traefik.me/auth/google/callback', $query['redirect_uri']);
        self::assertSame('offline', $query['access_type']);
        self::assertSame('consent', $query['prompt']);
        self::assertStringContainsString('gmail.readonly', $query['scope']);
        self::assertStringContainsString('calendar.readonly', $query['scope']);
        self::assertSame('st4te', $query['state']);
    }

    public function testAuthenticatedGetRefraichitSur401EtRetente(): void
    {
        $this->settings->setSecrets([
            'google_refresh_token' => 'r-old',
            'google_access_token' => 'stale-but-unexpired',
            'google_token_expires_at' => (string) (time() + 3600),
        ]);
        $calls = 0;
        $apiCalls = 0;
        $client = new MockHttpClient(function (string $method, string $url, array $options) use (&$calls, &$apiCalls) {
            ++$calls;
            if ($method === 'POST' && str_contains($url, 'oauth2.googleapis.com/token')) {
                return new MockResponse(json_encode(['access_token' => 'fresh-tok', 'expires_in' => 3600]), ['http_code' => 200]);
            }
            ++$apiCalls;
            if ($apiCalls === 1) {
                return new MockResponse('{}', ['http_code' => 401]);
            }
            self::assertStringEndsWith('Bearer fresh-tok', array_values(array_filter($options['headers'], fn ($h) => str_starts_with($h, 'Authorization: Bearer ')))[0] ?? null);
            return new MockResponse(json_encode(['items' => []]), ['http_code' => 200]);
        });
        $provider = new GoogleTokenProvider($client, $this->settings);
        $result = $provider->authenticatedGet('https://gmail.googleapis.com/gmail/v1/users/me/messages', ['maxResults' => 5]);
        self::assertSame(['items' => []], $result);
        self::assertSame(3, $calls);
    }
}
