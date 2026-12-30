<?php
declare(strict_types=1);

namespace App\Widget\Connector;

use App\GitHub\GitHubApiException;
use App\GitHub\GitHubClient;
use App\Settings\SettingsService;

final class GitHubDependabotConnector implements \App\Widget\WidgetConnectorInterface
{
    public function __construct(
        private readonly GitHubClient $github,
        private readonly SettingsService $settings,
    ) {
    }

    public static function widgetId(): string
    {
        return 'github_dependabot';
    }

    public function fetch(): array
    {
        if (!$this->github->isConfigured()) {
            return ['configured' => false, 'items' => [], 'totalRepos' => 0];
        }

        $cfg = $this->settings->getConfig();
        [$selected, $filterMode, $filterRepos, $includeForks] = $this->selectSetup($cfg);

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
            $path = '/repos/' . rawurlencode($owner) . '/' . rawurlencode($repo) . '/dependabot/alerts';
            try {
                $rows = $this->github->get($path, ['state' => 'open', 'per_page' => 8]);
                $anySuccess = true;
                if (!is_array($rows)) {
                    continue;
                }
                foreach ($rows as $raw) {
                    if (!is_array($raw)) {
                        continue;
                    }
                    $advisory = is_array($raw['security_advisory'] ?? null) ? $raw['security_advisory'] : [];
                    $dependency = is_array($raw['dependency'] ?? null) ? $raw['dependency'] : [];
                    $pkg = is_array($dependency['package'] ?? null) ? $dependency['package'] : [];
                    $createdAt = (string) ($raw['created_at'] ?? '');
                    try {
                        $dt = new \DateTimeImmutable($createdAt);
                        $createdAtIso = $dt->format(DATE_ATOM);
                    } catch (\Throwable) {
                        $createdAtIso = $createdAt;
                    }
                    $items[] = [
                        'repoFullName' => $fullName,
                        'number' => (int) ($raw['number'] ?? 0),
                        'state' => (string) ($raw['state'] ?? ''),
                        'severity' => (string) ($advisory['severity'] ?? ''),
                        'summary' => (string) ($advisory['summary'] ?? ''),
                        'package' => (string) ($pkg['name'] ?? ''),
                        'ecosystem' => (string) ($pkg['ecosystem'] ?? ''),
                        'manifestPath' => (string) ($dependency['manifest_path'] ?? ''),
                        'htmlUrl' => (string) ($raw['html_url'] ?? ''),
                        'createdAtIso' => $createdAtIso,
                    ];
                }
            } catch (GitHubApiException $e) {
                if ($e->getStatusCode() === 404) {
                    $anySuccess = true;
                    continue;
                }
                if ($lastEx === null) {
                    $lastEx = $e;
                }
            }
        }

        if ($items === [] && $lastEx !== null && !$anySuccess) {
            throw $lastEx;
        }

        $sevOrder = ['critical' => 0, 'high' => 1, 'medium' => 2, 'low' => 3, 'unknown' => 4];
        usort($items, static function (array $a, array $b) use ($sevOrder): int {
            $sa = $sevOrder[strtolower($a['severity'])] ?? 4;
            $sb = $sevOrder[strtolower($b['severity'])] ?? 4;
            if ($sa !== $sb) {
                return $sa <=> $sb;
            }
            return strcmp($b['createdAtIso'], $a['createdAtIso']);
        });
        $items = array_slice($items, 0, 30);

        return [
            'configured' => true,
            'totalRepos' => count($selected),
            'items' => $items,
        ];
    }

    /** @return array{0:list<array>,1:string,2:list<string>,3:bool} */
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
        return [$selected, $filterMode, $filterRepos, $includeForks];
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
