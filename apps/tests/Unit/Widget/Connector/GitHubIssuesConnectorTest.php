<?php
namespace App\Tests\Unit\Widget\Connector;

use App\GitHub\GitHubApiException;
use App\GitHub\GitHubClient;
use App\Settings\SettingsService;
use App\Widget\Connector\GitHubIssuesConnector;
use Doctrine\DBAL\DriverManager;
use PHPUnit\Framework\TestCase;

class GitHubIssuesConnectorTest extends TestCase
{
    private function settings(array $extra = []): SettingsService
    {
        $conn = DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true]);
        (new \App\Persistence\SchemaFactory())->createTables($conn);
        $box = new \App\Security\SecretBox(str_repeat('a', 32));
        $s = new SettingsService($conn, $box);
        $s->setSecrets(['github_token' => 'tok']);
        if ($extra !== []) {
            $s->update($extra);
        }
        return $s;
    }

    private function githubMock(array $searchResponses, array $orgs = ['hackariens']): GitHubClient
    {
        $mock = $this->createStub(GitHubClient::class);
        $mock->method('isConfigured')->willReturn(true);
        $mock->method('getUserLogin')->willReturn('koromerzhin');
        $mock->method('getOrgLogins')->willReturn($orgs);

        $mock->method('get')->willReturnCallback(function (string $path, array $query = []) use ($searchResponses) {
            $q = (string) ($query['q'] ?? '');
            foreach ($searchResponses as $needle => $resp) {
                if (str_contains($q, $needle)) {
                    if ($resp instanceof \Throwable) {
                        throw $resp;
                    }
                    return ['items' => $resp];
                }
            }
            return ['items' => []];
        });
        return $mock;
    }

    public function testFiltersExternalAndDedupes(): void
    {
        $issueRita = [
            'number' => 1,
            'title' => 'Fix bug',
            'html_url' => 'https://github.com/koromerzhin/rita/issues/1',
            'repository_url' => 'https://api.github.com/repos/koromerzhin/rita',
            'user' => ['login' => 'koromerzhin'],
            'labels' => [['name' => 'bug', 'color' => 'ff0000']],
            'assignees' => [],
            'updated_at' => '2026-12-29T10:00:00Z',
            'comments' => 2,
        ];
        $prDemo = [
            'number' => 5,
            'title' => 'Add feature',
            'html_url' => 'https://github.com/hackariens/demo/pull/5',
            'repository_url' => 'https://api.github.com/repos/hackariens/demo',
            'user' => ['login' => 'someone'],
            'pull_request' => ['url' => 'x'],
            'requested_reviewers' => [['login' => 'koromerzhin']],
            'updated_at' => '2026-12-28T10:00:00Z',
            'comments' => 0,
        ];
        $externalIssue = [
            'number' => 99,
            'title' => 'External',
            'html_url' => 'https://github.com/laravel/framework/issues/99',
            'repository_url' => 'https://api.github.com/repos/laravel/framework',
            'user' => ['login' => 'taylor'],
            'updated_at' => '2026-12-29T11:00:00Z',
        ];

        $searchResponses = [
            'involves:koromerzhin' => [$issueRita, $externalIssue],
            'is:pr involves:koromerzhin' => [$issueRita], // duplicate
            'review-requested:koromerzhin' => [$prDemo],
        ];

        $github = $this->githubMock($searchResponses);
        $settings = $this->settings();
        $conn = new GitHubIssuesConnector($github, $settings);
        $res = $conn->fetch();

        $this->assertTrue($res['configured']);
        $this->assertCount(2, $res['items']);
        $types = array_column($res['items'], 'type');
        $this->assertContains('issue', $types);
        $this->assertContains('pr', $types);
        // review-requested item first
        $this->assertTrue($res['items'][0]['isReviewRequested']);
        // external excluded
        $repos = array_column($res['items'], 'repoFullName');
        $this->assertNotContains('laravel/framework', $repos);
    }

    public function testSelectedFilterIndependent(): void
    {
        $issueRita = [
            'number' => 1,
            'title' => 'Fix bug',
            'html_url' => 'https://github.com/koromerzhin/rita/issues/1',
            'repository_url' => 'https://api.github.com/repos/koromerzhin/rita',
            'user' => ['login' => 'koromerzhin'],
            'updated_at' => '2026-12-29T10:00:00Z',
        ];
        $prDemo = [
            'number' => 5,
            'title' => 'Add feature',
            'html_url' => 'https://github.com/hackariens/demo/pull/5',
            'repository_url' => 'https://api.github.com/repos/hackariens/demo',
            'user' => ['login' => 'someone'],
            'pull_request' => ['url' => 'x'],
            'updated_at' => '2026-12-28T10:00:00Z',
        ];

        $searchResponses = [
            'involves:koromerzhin' => [$issueRita],
            'is:pr involves:koromerzhin' => [],
            'review-requested:koromerzhin' => [$prDemo],
        ];

        $github = $this->githubMock($searchResponses);
        $settings = $this->settings(['issuesRepoFilter' => ['mode' => 'selected', 'repos' => ['koromerzhin/rita']]]);
        $conn = new GitHubIssuesConnector($github, $settings);
        $res = $conn->fetch();

        $repos = array_column($res['items'], 'repoFullName');
        $this->assertContains('koromerzhin/rita', $repos);
        $this->assertNotContains('hackariens/demo', $repos);
    }

    public function testNotConfigured(): void
    {
        $mock = $this->createStub(GitHubClient::class);
        $mock->method('isConfigured')->willReturn(false);
        $settings = $this->settings();
        $conn = new GitHubIssuesConnector($mock, $settings);
        $res = $conn->fetch();
        $this->assertFalse($res['configured']);
        $this->assertSame([], $res['items']);
    }
}
