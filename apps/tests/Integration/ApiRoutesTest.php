<?php

declare(strict_types=1);

namespace App\Tests\Integration;

use App\Persistence\SchemaFactory;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Contracts\HttpClient\HttpClientInterface;

final class ApiRoutesTest extends WebTestCase
{
    private KernelBrowser $client;

    protected function setUp(): void
    {
        self::ensureKernelShutdown();
        $this->client = self::createClient(['environment' => 'test']);
        $this->client->disableReboot();
        $dbPath = dirname(__DIR__, 2) . '/var/test_rita.db';
        if (file_exists($dbPath)) {
            unlink($dbPath);
        }
        $conn = static::getContainer()->get('doctrine.dbal.default_connection');
        SchemaFactory::createTables($conn);
    }

    public function testSettingsSecretsMasquesEtValidationIntervalleEtCsrf(): void
    {
        $this->client->request('GET', '/api/settings');
        self::assertResponseIsSuccessful();
        $data = json_decode($this->client->getResponse()->getContent(), true);
        self::assertSame('dark', $data['theme']);

        $this->client->request('PUT', '/api/settings', [], [], ['CONTENT_TYPE' => 'application/json'], json_encode(['theme' => 'dark', 'secrets' => ['github_token' => 'ghp_topsecret_999']]));
        self::assertResponseIsSuccessful();
        self::assertStringNotContainsString('ghp_topsecret_999', $this->client->getResponse()->getContent());

        $this->client->request('PUT', '/api/settings', [], [], ['CONTENT_TYPE' => 'application/json'], json_encode(['theme' => 'light', 'widgets' => ['gmail' => ['intervalSeconds' => 30]]]));
        self::assertResponseStatusCodeSame(400);

        $this->client->request('PUT', '/api/settings', [], [], ['CONTENT_TYPE' => 'application/json'], json_encode(['theme' => 'light', 'widgets' => ['gmail' => ['intervalSeconds' => 180]]]));
        self::assertResponseIsSuccessful();
        $this->client->request('GET', '/api/settings');
        $data = json_decode($this->client->getResponse()->getContent(), true);
        self::assertSame(180, $data['widgets']['gmail']['intervalSeconds']);
        self::assertSame('light', $data['theme']);

        // CSRF cross-site bloqué (Review Focus)
        $this->client->request('PUT', '/api/settings', [], [], ['CONTENT_TYPE' => 'application/json', 'HTTP_SEC_FETCH_SITE' => 'cross-site'], json_encode(['theme' => 'dark']));
        self::assertResponseStatusCodeSame(403);
        $this->client->request('GET', '/api/settings');
        self::assertSame('light', json_decode($this->client->getResponse()->getContent(), true)['theme']);
    }

    public function testImportJsonOAuthEtConnectCallbackDisconnectEtSpa(): void
    {
        $path = tempnam(sys_get_temp_dir(), 'cs_') . '.json';
        file_put_contents($path, json_encode(['web' => ['client_id' => 'abc.apps.googleusercontent.com', 'client_secret' => 'shh']]));
        $file = new UploadedFile($path, 'client_secret.json', 'application/json', null, true);
        $this->client->request('POST', '/api/settings/google-client-json', [], ['file' => $file]);
        self::assertResponseIsSuccessful();
        $data = json_decode($this->client->getResponse()->getContent(), true);
        self::assertTrue($data['ok']);
        self::assertSame('https://rita.traefik.me/auth/google/callback', $data['redirectUri']);
        self::assertStringNotContainsString('shh', $this->client->getResponse()->getContent());

        $this->client->request('GET', '/auth/google/connect');
        self::assertResponseStatusCodeSame(302);
        $location = $this->client->getResponse()->headers->get('Location');
        self::assertStringStartsWith('https://accounts.google.com', $location);

        $this->client->request('GET', '/auth/google/callback?state=mauvais&code=x');
        self::assertResponseStatusCodeSame(302);
        self::assertStringContainsString('/reglages?google=error', $this->client->getResponse()->headers->get('Location'));

        $this->client->request('POST', '/auth/google/disconnect');
        self::assertResponseIsSuccessful();
        self::assertSame(['ok' => true], json_decode($this->client->getResponse()->getContent(), true));

        $this->client->request('PUT', '/api/settings', [], [], ['CONTENT_TYPE' => 'application/json'], json_encode(['theme' => 'light']));
        $this->client->request('GET', '/');
        self::assertResponseIsSuccessful();
        self::assertStringContainsString('<div id="app">', $this->client->getResponse()->getContent());
        self::assertStringContainsString('data-theme="light"', $this->client->getResponse()->getContent());

        $this->client->request('GET', '/reglages');
        self::assertResponseIsSuccessful();
    }

    public function testGeocodageVilleAvecMockHttp(): void
    {
        $mock = new MockHttpClient(fn (string $method, string $url) => new MockResponse(json_encode([
            'results' => [['id' => 2988507, 'name' => 'Paris', 'admin1' => 'Île-de-France', 'country' => 'France', 'latitude' => 48.85, 'longitude' => 2.35, 'timezone' => 'Europe/Paris']],
        ]), ['http_code' => 200]));
        static::getContainer()->set(HttpClientInterface::class, $mock);
        $this->client->request('GET', '/api/weather/cities?q=Paris');
        self::assertResponseIsSuccessful();
        $res = json_decode($this->client->getResponse()->getContent(), true);
        self::assertSame('Paris', $res[0]['name']);
        self::assertSame('Île-de-France', $res[0]['admin1']);

        $this->client->request('GET', '/api/weather/cities?q=P');
        self::assertSame([], json_decode($this->client->getResponse()->getContent(), true));
    }
}
