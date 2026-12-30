<?php

declare(strict_types=1);

namespace App\Tests\Unit\GitHub;

use App\GitHub\GitHubApiException;
use App\GitHub\GitHubClient;
use App\Persistence\SchemaFactory;
use App\Security\SecretBox;
use App\Service\ErrorSanitizer;
use App\Settings\SettingsService;
use Doctrine\DBAL\DriverManager;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Cache\Adapter\ArrayAdapter;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

final class GitHubClientTest extends TestCase
{
    private SettingsService $settings;

    protected function setUp(): void
    {
        $conn = DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true]);
        SchemaFactory::createTables($conn);
        $this->settings = new SettingsService($conn, new SecretBox('test-app-secret'));
    }

    private function client(MockHttpClient $http): GitHubClient
    {
        return new GitHubClient($http, $this->settings, new ArrayAdapter(), new ErrorSanitizer());
    }

    public function testTokenAbsentLeveException(): void
    {
        $http = new MockHttpClient(fn () => new MockResponse('{}'));
        try {
            $this->client($http)->get('/user');
            self::fail('GitHubApiException attendue');
        } catch (GitHubApiException $e) {
            self::assertSame(0, $e->statusCode);
        }
        self::assertSame(0, $http->getRequestsCount());
    }

    public function testGetEnvoieHeadersEtQueryEncodee(): void
    {
        $this->settings->setSecrets(['github_token' => 'ghp_x']);
        $http = new MockHttpClient(function (string $method, string $url, array $options) {
            self::assertSame('GET', $method);
            self::assertStringStartsWith('https://api.github.com/search/issues?', $url);
            self::assertStringContainsString('q=', $url);
            self::assertStringContainsString('involves:koromerzhin', urldecode($url));
            self::assertContains('Authorization: Bearer ghp_x', $options['headers']);
            self::assertContains('Accept: application/vnd.github+json', $options['headers']);
            return new MockResponse(json_encode(['total_count' => 1, 'items' => []]), ['http_code' => 200]);
        });
        $res = $this->client($http)->get('/search/issues', ['q' => 'is:open involves:koromerzhin']);
        self::assertSame(1, $res['total_count']);
    }

    public function testQuota403MessageAssainiSansToken(): void
    {
        $this->settings->setSecrets(['github_token' => 'ghp_secret_123']);
        $reset = time() + 1200;
        $http = new MockHttpClient(fn () => new MockResponse(
            json_encode(['message' => 'API rate limit exceeded for token ghp_secret_123']),
            ['http_code' => 403, 'response_headers' => ['X-RateLimit-Remaining: 0', 'X-RateLimit-Reset: ' . $reset]]
        ));
        try {
            $this->client($http)->get('/user');
            self::fail('GitHubApiException attendue');
        } catch (GitHubApiException $e) {
            self::assertSame(403, $e->statusCode);
            self::assertStringContainsString('quota', mb_strtolower($e->getMessage()));
            self::assertStringNotContainsString('ghp_secret_123', $e->getMessage());
            self::assertNotNull($e->rateLimitResetIso);
        }
    }

    public function testListReposPagineEtMappe(): void
    {
        $this->settings->setSecrets(['github_token' => 'ghp_x']);
        $urls = [];
        $http = new MockHttpClient(function (string $method, string $url) use (&$urls) {
            $urls[] = $url;
            $path = parse_url($url, PHP_URL_PATH);
            if ($path === '/user/repos') {
                return new MockResponse(json_encode([
                    ['full_name' => 'koromerzhin/alpha', 'private' => false, 'owner' => ['login' => 'koromerzhin'], 'archived' => false, 'fork' => true, 'default_branch' => 'develop', 'html_url' => 'https://github.com/koromerzhin/alpha'],
                    ['full_name' => 'koromerzhin/priv', 'private' => true, 'owner' => ['login' => 'koromerzhin'], 'archived' => false, 'fork' => false, 'default_branch' => 'main', 'html_url' => 'https://github.com/koromerzhin/priv'],
                ]), ['http_code' => 200]);
            }
            if ($path === '/user/orgs') {
                return new MockResponse(json_encode([['login' => 'hackariens']]), ['http_code' => 200]);
            }
            if ($path === '/orgs/hackariens/repos') {
                return new MockResponse(json_encode([
                    ['full_name' => 'hackariens/core', 'private' => true, 'owner' => ['login' => 'hackariens'], 'archived' => true, 'fork' => false, 'default_branch' => 'main', 'html_url' => 'https://github.com/hackariens/core'],
                ]), ['http_code' => 200]);
            }
            self::fail('URL inattendue ' . $url);
        });

        $repos = $this->client($http)->listRepos();
        self::assertCount(3, $repos);
        self::assertCount(3, $urls);
        $byFull = array_column($repos, null, 'fullName');
        self::assertSame(['fullName' => 'koromerzhin/alpha', 'private' => false, 'org' => false, 'archived' => false, 'fork' => true, 'defaultBranch' => 'develop', 'htmlUrl' => 'https://github.com/koromerzhin/alpha', 'openIssuesCount' => 0, 'stars' => 0], $byFull['koromerzhin/alpha']);
        self::assertTrue($byFull['hackariens/core']['org']);
        self::assertTrue($byFull['hackariens/core']['archived']);
        self::assertTrue($byFull['koromerzhin/priv']['private']);
    }
}
