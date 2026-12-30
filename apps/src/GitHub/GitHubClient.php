<?php

declare(strict_types=1);

namespace App\GitHub;

use App\Service\ErrorSanitizer;
use App\Settings\SettingsService;
use Symfony\Contracts\Cache\CacheInterface;
use Symfony\Contracts\Cache\ItemInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;
use Symfony\Contracts\HttpClient\ResponseInterface;

class GitHubClient
{
    private const BASE_URL = 'https://api.github.com';

    public function __construct(
        private readonly HttpClientInterface $httpClient,
        private readonly SettingsService $settings,
        private readonly CacheInterface $cache,
        private readonly ErrorSanitizer $sanitizer,
    ) {
    }

    public function isConfigured(): bool
    {
        return (bool) $this->settings->getSecret('github_token');
    }

    public function get(string $pathOrUrl, array $query = []): array
    {
        $response = $this->rawRequest('GET', $pathOrUrl, $query);
        if ($response->getStatusCode() >= 400) {
            throw $this->buildException($response);
        }
        return $response->toArray(false);
    }

    public function getUserLogin(): string
    {
        return (string) $this->cache->get('github_user_login', function (ItemInterface $item): string {
            $item->expiresAfter(3600);
            $data = $this->get('/user');
            return (string) ($data['login'] ?? '');
        });
    }

    public function getOrgLogins(): array
    {
        /** @var list<string> $orgs */
        $orgs = $this->cache->get('github_user_orgs', function (ItemInterface $item): array {
            $item->expiresAfter(3600);
            $rows = $this->get('/user/orgs', ['per_page' => 100]);
            $logins = [];
            foreach ($rows as $row) {
                if (!empty($row['login'])) {
                    $logins[] = (string) $row['login'];
                }
            }
            return array_slice(array_values(array_unique($logins)), 0, 10);
        });
        return $orgs;
    }

    public function listRepos(): array
    {
        /** @var list<array> $repos */
        $repos = $this->cache->get('github_repos_list', function (ItemInterface $item): array {
            $item->expiresAfter(900);
            $orgLogins = $this->getOrgLogins();
            $byName = [];

            for ($page = 1; $page <= 3; ++$page) {
                $batch = $this->get('/user/repos', [
                    'affiliation' => 'owner',
                    'per_page' => 100,
                    'sort' => 'full_name',
                    'page' => $page,
                ]);
                foreach ($batch as $r) {
                    $mapped = $this->mapRepo($r, $orgLogins);
                    $byName[$mapped['fullName']] = $mapped;
                }
                if (count($batch) < 100) {
                    break;
                }
            }

            foreach ($orgLogins as $org) {
                for ($page = 1; $page <= 3; ++$page) {
                    $batch = $this->get('/orgs/' . rawurlencode($org) . '/repos', [
                        'type' => 'all',
                        'per_page' => 100,
                        'page' => $page,
                    ]);
                    foreach ($batch as $r) {
                        $mapped = $this->mapRepo($r, $orgLogins);
                        $byName[$mapped['fullName']] = $mapped;
                    }
                    if (count($batch) < 100) {
                        break;
                    }
                }
            }

            $all = array_values($byName);
            usort($all, static fn (array $a, array $b): int => strcmp($a['fullName'], $b['fullName']));
            return $all;
        });
        return $repos;
    }

    public function countOpenPullRequests(string $fullName): int
    {
        $cacheKey = 'github_open_pr_count_' . md5($fullName);
        return (int) $this->cache->get($cacheKey, function (ItemInterface $item) use ($fullName): int {
            $item->expiresAfter(900);
            $path = '/repos/' . implode('/', array_map('rawurlencode', explode('/', $fullName))) . '/pulls';
            try {
                $response = $this->rawRequest('GET', $path, ['state' => 'open', 'per_page' => 1]);
                if ($response->getStatusCode() >= 400) {
                    throw $this->buildException($response);
                }
                $headers = $response->getHeaders(false);
                $link = $headers['link'][0] ?? '';
                if (is_string($link) && preg_match('/[?&]page=(\d+)>; rel="last"/', $link, $m)) {
                    return (int) $m[1];
                }
                $data = $response->toArray(false);
                return is_array($data) ? count($data) : 0;
            } catch (\Throwable $e) {
                if ($e instanceof GitHubApiException) {
                    throw $e;
                }
                throw new GitHubApiException('Serveur GitHub injoignable (erreur réseau ou délai dépassé).', 0, null, $e);
            }
        });
    }

    private function mapRepo(array $r, array $orgLogins): array
    {
        $owner = (string) ($r['owner']['login'] ?? '');
        return [
            'fullName' => (string) ($r['full_name'] ?? ''),
            'private' => (bool) ($r['private'] ?? false),
            'org' => in_array($owner, $orgLogins, true),
            'archived' => (bool) ($r['archived'] ?? false),
            'fork' => (bool) ($r['fork'] ?? false),
            'defaultBranch' => (string) ($r['default_branch'] ?? 'main'),
            'htmlUrl' => (string) ($r['html_url'] ?? ''),
            'openIssuesCount' => (int) ($r['open_issues_count'] ?? 0),
            'stars' => (int) ($r['stargazers_count'] ?? 0),
        ];
    }

    private function rawRequest(string $method, string $pathOrUrl, array $query = []): ResponseInterface
    {
        $token = $this->settings->getSecret('github_token');
        if ($token === null || $token === '') {
            throw new GitHubApiException('Token GitHub non configuré', 0, null);
        }
        $url = str_starts_with($pathOrUrl, '/') ? self::BASE_URL . $pathOrUrl : $pathOrUrl;

        try {
            return $this->httpClient->request($method, $url, [
                'query' => $query,
                'headers' => [
                    'Authorization' => 'Bearer ' . $token,
                    'Accept' => 'application/vnd.github+json',
                    'X-GitHub-Api-Version' => '2022-11-28',
                ],
            ]);
        } catch (\Throwable $e) {
            throw new GitHubApiException('Serveur GitHub injoignable (erreur réseau ou délai dépassé).', 0, null, $e);
        }
    }

    private function buildException(ResponseInterface $response): GitHubApiException
    {
        $status = $response->getStatusCode();
        $headers = $response->getHeaders(false);
        $body = json_decode($response->getContent(false), true);
        $detail = is_array($body) && isset($body['message']) && is_string($body['message']) ? $body['message'] : '';
        $token = $this->settings->getSecret('github_token');
        if (is_string($token) && $token !== '') {
            $detail = str_replace($token, '[masqué]', $detail);
        }
        $detail = $this->sanitizer->sanitize($detail);

        $rateLimitResetIso = null;
        $msg = 'Erreur GitHub HTTP ' . $status . ($detail !== '' ? ' — ' . $detail : '');

        if (in_array($status, [403, 429], true) && ($headers['x-ratelimit-remaining'][0] ?? '') === '0') {
            $resetTs = isset($headers['x-ratelimit-reset'][0]) ? (int) $headers['x-ratelimit-reset'][0] : null;
            if ($resetTs !== null && $resetTs > 0) {
                $dt = (new \DateTimeImmutable('@' . $resetTs))->setTimezone(new \DateTimeZone('Europe/Paris'));
                $rateLimitResetIso = $dt->format(DATE_ATOM);
                $msg .= ' — quota GitHub atteint, réinitialisation à ' . $dt->format('H:i');
            } else {
                $msg .= ' — quota GitHub atteint';
            }
        }

        return new GitHubApiException($this->sanitizer->sanitize($msg), $status, $rateLimitResetIso);
    }
}
