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
        // Seed one connected account
        $this->settings->addGoogleAccount([
            'email' => 'moi@example.fr',
            'accessToken' => 'expired',
            'refreshToken' => 'r-old',
            'expiresAt' => 100,
            'connected' => true,
        ]);
    }

    public function testRefreshConserveLeRefreshToken(): void
    {
        $client = new MockHttpClient(function (string $method, string $url, array $options) {
            self::assertSame('POST', $method);
            self::assertStringContainsString('oauth2.googleapis.com/token', $url);
            self::assertStringContainsString('grant_type=refresh_token', $options['body']);
            self::assertStringContainsString('refresh_token=r-old', $options['body']);
            return new MockResponse(json_encode(['access_token' => 'ya29.new', 'expires_in' => 3600]), ['http_code' => 200]);
        });

        $provider = new GoogleTokenProvider($client, $this->settings);
        self::assertSame('ya29.new', $provider->getValidAccessToken('moi@example.fr'));
        $acc = $this->settings->getGoogleAccountByEmail('moi@example.fr');
        self::assertSame('r-old', $acc['refreshToken']);
        self::assertSame('ya29.new', $acc['accessToken']);
    }

    public function testInvalidGrantEffaceCompteEtLeveMessageReconnect(): void
    {
        $client = new MockHttpClient(fn () => new MockResponse(json_encode(['error' => 'invalid_grant']), ['http_code' => 400]));

        $provider = new GoogleTokenProvider($client, $this->settings);
        try {
            $provider->getValidAccessToken('moi@example.fr');
            self::fail('GoogleAuthException attendue');
        } catch (GoogleAuthException $e) {
            self::assertMatchesRegularExpression('/reconnectez/i', $e->getMessage());
        }
        self::assertNull($this->settings->getGoogleAccountByEmail('moi@example.fr'));
        self::assertFalse($provider->isConnected());
    }

    public function testNonConnecteRetourneNullSansAppelHttp(): void
    {
        $conn = DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true]);
        SchemaFactory::createTables($conn);
        $settings = new SettingsService($conn, new SecretBox('test-app-secret'));
        $settings->setSecrets([
            'google_client_id' => 'cid',
            'google_client_secret' => 'csecret',
        ]);
        $client = new MockHttpClient(fn () => new MockResponse('{}'));
        $provider = new GoogleTokenProvider($client, $settings);
        self::assertNull($provider->getValidAccessToken());
        self::assertSame(0, $client->getRequestsCount());
    }

    public function testExchangeCodeAjouteCompte(): void
    {
        $client = new MockHttpClient(function (string $method, string $url) {
            if (str_contains($url, 'oauth2.googleapis.com/token')) {
                return new MockResponse(json_encode(['access_token' => 'acc1', 'expires_in' => 3600, 'refresh_token' => 'r-new']), ['http_code' => 200]);
            }
            if (str_contains($url, 'gmail.googleapis.com/gmail/v1/users/me/profile')) {
                return new MockResponse(json_encode(['emailAddress' => 'moi@example.fr']), ['http_code' => 200]);
            }
            self::fail('URL inattendue: ' . $url);
        });

        $provider = new GoogleTokenProvider($client, $this->settings);
        $email = $provider->exchangeCode('code123');
        self::assertSame('moi@example.fr', $email);
        $acc = $this->settings->getGoogleAccountByEmail('moi@example.fr');
        self::assertSame('r-new', $acc['refreshToken']);
        self::assertSame('acc1', $acc['accessToken']);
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
        $client = new MockHttpClient(function (string $method, string $url, array $options) {
            if ($method === 'POST' && str_contains($url, 'oauth2.googleapis.com/token')) {
                return new MockResponse(json_encode(['access_token' => 'fresh-tok', 'expires_in' => 3600]), ['http_code' => 200]);
            }
            static $apiCalls = 0;
            $apiCalls++;
            if ($apiCalls === 1) {
                return new MockResponse('{}', ['http_code' => 401]);
            }
            return new MockResponse(json_encode(['items' => []]), ['http_code' => 200]);
        });
        $provider = new GoogleTokenProvider($client, $this->settings);
        $result = $provider->authenticatedGet('https://gmail.googleapis.com/gmail/v1/users/me/messages', ['maxResults' => 5]);
        self::assertSame(['items' => []], $result);
    }

    public function testGetAccountsReturnsList(): void
    {
        $client = new MockHttpClient(fn () => new MockResponse('{}'));
        $provider = new GoogleTokenProvider($client, $this->settings);
        $accounts = $provider->getAccounts();
        self::assertCount(1, $accounts);
        self::assertSame('moi@example.fr', $accounts[0]['email']);
    }

    public function testRevokeAccountRemovesAccount(): void
    {
        $client = new MockHttpClient(fn () => new MockResponse('{}', ['http_code' => 200]));
        $provider = new GoogleTokenProvider($client, $this->settings);
        $provider->revokeAccount('moi@example.fr');
        self::assertNull($this->settings->getGoogleAccountByEmail('moi@example.fr'));
        self::assertFalse($provider->isConnected());
    }
}
