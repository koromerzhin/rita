<?php
namespace App\Tests\Unit\Widget\Connector;

use App\GitHub\GitHubClient;
use App\Settings\SettingsService;
use App\Widget\Connector\GitHubActionsConnector;
use Doctrine\DBAL\DriverManager;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

class GitHubActionsConnectorTest extends TestCase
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

    public function testFiltersAndAggregates(): void
    {
        $repos = [
            ['fullName' => 'a/archived', 'archived' => true, 'fork' => false, 'defaultBranch' => 'main', 'htmlUrl' => 'u'],
            ['fullName' => 'b/fork', 'archived' => false, 'fork' => true, 'defaultBranch' => 'main', 'htmlUrl' => 'u'],
            ['fullName' => 'c/active', 'archived' => false, 'fork' => false, 'defaultBranch' => 'main', 'htmlUrl' => 'u'],
        ];

        $github = $this->createStub(GitHubClient::class);
        $github->method('isConfigured')->willReturn(true);
        $github->method('listRepos')->willReturn($repos);

        $settings = $this->settings(['ciIncludeForks' => false]);

        $http = new MockHttpClient(function (string $method, string $url) {
            if (str_contains($url, 'c/active')) {
                return new MockResponse(json_encode([
                    'workflow_runs' => [
                        ['workflow_id' => 1, 'name' => 'CI', 'status' => 'completed', 'conclusion' => 'success', 'created_at' => '2026-12-29T10:00:00Z', 'html_url' => 'u1', 'run_number' => 1],
                        ['workflow_id' => 1, 'name' => 'CI', 'status' => 'completed', 'conclusion' => 'failure', 'created_at' => '2026-12-28T10:00:00Z', 'html_url' => 'u2', 'run_number' => 2],
                        ['workflow_id' => 2, 'name' => 'Lint', 'status' => 'completed', 'conclusion' => 'failure', 'created_at' => '2026-12-27T10:00:00Z', 'html_url' => 'u3', 'run_number' => 3],
                        ['workflow_id' => 3, 'name' => 'Build', 'status' => 'in_progress', 'conclusion' => null, 'created_at' => '2026-12-26T10:00:00Z', 'html_url' => 'u4', 'run_number' => 4],
                        ['workflow_id' => 4, 'name' => 'Old', 'status' => 'completed', 'conclusion' => 'success', 'created_at' => '2026-12-25T10:00:00Z', 'html_url' => 'u5', 'run_number' => 5],
                    ],
                ]), ['http_code' => 200]);
            }
            if (str_contains($url, 'b/fork')) {
                return new MockResponse(json_encode(['workflow_runs' => []]), ['http_code' => 200]);
            }
            return new MockResponse('', ['http_code' => 403]);
        });

        $conn = new GitHubActionsConnector($github, $settings, $http);
        $res = $conn->fetch();

        $this->assertTrue($res['configured']);
        $this->assertSame(1, $res['totalRepos']); // archived & fork excluded, only active
        $this->assertCount(1, $res['repos']);
        $repo = $res['repos'][0];
        $this->assertSame('c/active', $repo['fullName']);
        $this->assertSame('in_progress', $repo['status']);
        $this->assertCount(3, $repo['runs']);
    }

    public function testFailureStatusAndFailingName(): void
    {
        $repos = [
            ['fullName' => 'c/active', 'archived' => false, 'fork' => false, 'defaultBranch' => 'main', 'htmlUrl' => 'u'],
        ];

        $github = $this->createStub(GitHubClient::class);
        $github->method('isConfigured')->willReturn(true);
        $github->method('listRepos')->willReturn($repos);

        $settings = $this->settings();

        $http = new MockHttpClient(function (string $method, string $url) {
            return new MockResponse(json_encode([
                'workflow_runs' => [
                    ['workflow_id' => 2, 'name' => 'Lint', 'status' => 'completed', 'conclusion' => 'failure', 'created_at' => '2026-12-29T10:00:00Z', 'html_url' => 'u3', 'run_number' => 3],
                    ['workflow_id' => 3, 'name' => 'Build', 'status' => 'completed', 'conclusion' => 'failure', 'created_at' => '2026-12-28T10:00:00Z', 'html_url' => 'u4', 'run_number' => 4],
                ],
            ]), ['http_code' => 200]);
        });

        $conn = new GitHubActionsConnector($github, $settings, $http);
        $res = $conn->fetch();
        $repo = $res['repos'][0];
        $this->assertSame('failure', $repo['status']);
        $this->assertSame('Lint', $repo['failingWorkflowName']);
    }

    public function testOneRepo403DoesNotBreakOthers(): void
    {
        $repos = [
            ['fullName' => 'a/bad', 'archived' => false, 'fork' => false, 'defaultBranch' => 'main', 'htmlUrl' => 'u'],
            ['fullName' => 'c/good', 'archived' => false, 'fork' => false, 'defaultBranch' => 'main', 'htmlUrl' => 'u'],
        ];
        $github = $this->createStub(GitHubClient::class);
        $github->method('isConfigured')->willReturn(true);
        $github->method('listRepos')->willReturn($repos);
        $settings = $this->settings();

        $http = new MockHttpClient(function (string $method, string $url) {
            if (str_contains($url, 'a/bad')) {
                return new MockResponse('', ['http_code' => 403]);
            }
            return new MockResponse(json_encode(['workflow_runs' => []]), ['http_code' => 200]);
        });

        $conn = new GitHubActionsConnector($github, $settings, $http);
        $res = $conn->fetch();
        $this->assertCount(1, $res['repos']);
        $this->assertSame('c/good', $res['repos'][0]['fullName']);
    }

    public function testNotConfigured(): void
    {
        $github = $this->createStub(GitHubClient::class);
        $github->method('isConfigured')->willReturn(false);
        $settings = $this->settings();
        $http = new MockHttpClient([]);
        $conn = new GitHubActionsConnector($github, $settings, $http);
        $res = $conn->fetch();
        $this->assertFalse($res['configured']);
        $this->assertSame(0, $res['totalRepos']);
    }
}
