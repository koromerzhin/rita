<?php
declare(strict_types=1);

namespace App\Widget\Connector;

use App\GitHub\GitHubApiException;
use App\GitHub\GitHubClient;
use App\Settings\SettingsService;

final class GitHubTagsBranchesConnector implements \App\Widget\WidgetConnectorInterface
{
    public function __construct(
        private readonly GitHubClient $github,
        private readonly SettingsService $settings,
    ) {
    }

    public static function widgetId(): string
    {
        return 'github_tags_branches';
    }

    public function fetch(): array
    {
        if (!$this->github->isConfigured()) {
            return ['configured' => false, 'items' => [], 'totalRepos' => 0];
        }

        $cfg = $this->settings->getConfig();
        [$selected] = $this->selectSetup($cfg);

        $items = [];
        $lastEx = null;
        $anySuccess = false;

        foreach ($selected as $r) {
            $fullName = (string) ($r['fullName'] ?? '');
            if ($fullName === '') {
                continue;
            }
            $parts = explode('/', $fullName, 2);
            if (count($parts) !== 2) {
                continue;
            }
            [$owner, $repo] = $parts;
            $base = '/repos/' . rawurlencode($owner) . '/' . rawurlencode($repo);

            $tags = [];
            $branches = [];
            $repoSuccess = false;
            try {
                $rows = $this->github->get($base . '/tags', ['per_page' => 8]);
                $repoSuccess = true;
                if (is_array($rows)) {
                    foreach ($rows as $raw) {
                        if (!is_array($raw)) {
                            continue;
                        }
                        $commit = is_array($raw['commit'] ?? null) ? $raw['commit'] : [];
                        $tags[] = [
                            'name' => (string) ($raw['name'] ?? ''),
                            'sha' => substr((string) ($commit['sha'] ?? ''), 0, 7),
                        ];
                    }
                }
            } catch (GitHubApiException $e) {
                if ($e->getStatusCode() === 404) {
                    $repoSuccess = true;
                } elseif ($lastEx === null) {
                    $lastEx = $e;
                }
            }

            try {
                $rows = $this->github->get($base . '/branches', ['per_page' => 8]);
                $repoSuccess = true;
                if (is_array($rows)) {
                    foreach ($rows as $raw) {
                        if (!is_array($raw)) {
                            continue;
                        }
                        $commit = is_array($raw['commit'] ?? null) ? $raw['commit'] : [];
                        $branches[] = [
                            'name' => (string) ($raw['name'] ?? ''),
                            'sha' => substr((string) ($commit['sha'] ?? ''), 0, 7),
                            'protected' => (bool) ($raw['protected'] ?? false),
                        ];
                    }
                }
            } catch (GitHubApiException $e) {
                if ($e->getStatusCode() === 404) {
                    $repoSuccess = true;
                } elseif ($lastEx === null) {
                    $lastEx = $e;
                }
            }

            if ($repoSuccess) {
                $anySuccess = true;
            }
            if ($tags === [] && $branches === [] && !$repoSuccess) {
                continue;
            }

            $items[] = [
                'repoFullName' => $fullName,
                'tags' => $tags,
                'branches' => $branches,
            ];
        }

        if ($items === [] && $lastEx !== null && !$anySuccess) {
            throw $lastEx;
        }

        usort($items, static fn (array $a, array $b): int => strcmp($a['repoFullName'], $b['repoFullName']));

        return [
            'configured' => true,
            'totalRepos' => count($selected),
            'items' => array_slice($items, 0, 20),
        ];
    }

    /** @return array{0:list<array>} */
    private function selectSetup(array $cfg): array
    {
        $filter = $cfg['ciRepoFilter'] ?? ['mode' => 'all', 'repos' => []];
        $filterMode = is_array($filter) ? (string) ($filter['mode'] ?? 'all') : 'all';
        $filterRepos = is_array($filter['repos'] ?? null)
            ? array_map('strtolower', array_map('strval', $filter['repos']))
            : [];
        $includeForks = (bool) ($cfg['ciIncludeForks'] ?? false);
        $allRepos = $this->github->listRepos();
        $selected = $this->selectRepos($allRepos, $filterMode, $filterRepos, $includeForks);
        $selected = array_slice($selected, 0, 20);
        return [$selected];
    }

    /** @return list<array> */
    private function selectRepos(array $allRepos, string $filterMode, array $filterRepos, bool $includeForks): array
    {
        $selected = [];
        foreach ($allRepos as $r) {
            if (!is_array($r)) {
                continue;
            }
            $fullName = (string) ($r['fullName'] ?? '');
            if ($fullName === '') {
                continue;
            }
            if (!empty($r['archived'])) {
                if (!($filterMode === 'selected' && in_array(strtolower($fullName), $filterRepos, true))) {
                    continue;
                }
            }
            if ($filterMode === 'selected') {
                if (!in_array(strtolower($fullName), $filterRepos, true)) {
                    continue;
                }
            } else {
                if (!$includeForks && !empty($r['fork'])) {
                    continue;
                }
            }
            $selected[] = $r;
        }
        usort($selected, static function (array $a, array $b) use ($filterRepos, $filterMode): int {
            $aName = strtolower((string) ($a['fullName'] ?? ''));
            $bName = strtolower((string) ($b['fullName'] ?? ''));
            if ($filterMode === 'selected') {
                $aSel = in_array($aName, $filterRepos, true) ? 0 : 1;
                $bSel = in_array($bName, $filterRepos, true) ? 0 : 1;
                if ($aSel !== $bSel) {
                    return $aSel <=> $bSel;
                }
            }
            return strcmp($aName, $bName);
        });
        return $selected;
    }
}
