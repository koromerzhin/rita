<?php
declare(strict_types=1);

namespace App\Widget\Connector;

use App\GitHub\GitHubClient;
use App\Settings\SettingsService;
use Symfony\Contracts\HttpClient\HttpClientInterface;
use Symfony\Contracts\HttpClient\ResponseInterface;

final class GitHubActionsConnector implements \App\Widget\WidgetConnectorInterface
{
    public function __construct(
        private readonly GitHubClient $github,
        private readonly SettingsService $settings,
        private readonly HttpClientInterface $httpClient,
    ) {
    }

    public static function widgetId(): string
    {
        return 'github_actions';
    }

    public function fetch(): array
    {
        $cfg = $this->settings->getConfig();
        if (!$this->github->isConfigured()) {
            return [
                'configured' => false,
                'totalRepos' => 0,
                'failingCount' => 0,
                'runningCount' => 0,
                'successCount' => 0,
                'repos' => [],
            ];
        }

        $token = (string) ($this->settings->getSecret('github_token') ?? '');
        $includeForks = (bool) ($cfg['ciIncludeForks'] ?? false);
        $filter = $cfg['ciRepoFilter'] ?? ['mode' => 'all', 'repos' => []];
        $filterMode = is_array($filter) ? (string) ($filter['mode'] ?? 'all') : 'all';
        $filterRepos = is_array($filter['repos'] ?? null)
            ? array_map('strtolower', array_map('strval', $filter['repos']))
            : [];

        $allRepos = $this->github->listRepos();

        $selected = [];
        foreach ($allRepos as $r) {
            if (!is_array($r)) {
                continue;
            }
            if (!empty($r['archived'])) {
                // archived exclu sauf sélection explicite
                if (!($filterMode === 'selected' && in_array(strtolower((string) ($r['fullName'] ?? '')), $filterRepos, true))) {
                    continue;
                }
            }
            $fullName = (string) ($r['fullName'] ?? '');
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

        // trier ceux explicitement listés d'abord puis alphabétique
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

        $selected = array_slice($selected, 0, 100);

        $headers = [
            'Authorization' => 'Bearer ' . $token,
            'Accept' => 'application/vnd.github+json',
            'X-GitHub-Api-Version' => '2022-11-28',
        ];

        $repos = [];
        $chunks = array_chunk($selected, 5);
        foreach ($chunks as $chunk) {
            $responses = [];
            foreach ($chunk as $r) {
                $fullName = (string) ($r['fullName'] ?? '');
                $defaultBranch = (string) ($r['defaultBranch'] ?? 'main');
                $url = 'https://api.github.com/repos/' . $fullName . '/actions/runs';
                try {
                    $responses[$fullName] = $this->httpClient->request('GET', $url, [
                        'query' => ['branch' => $defaultBranch, 'per_page' => 10],
                        'headers' => $headers,
                    ]);
                } catch (\Throwable) {
                    $responses[$fullName] = null;
                }
            }
            foreach ($chunk as $r) {
                $fullName = (string) ($r['fullName'] ?? '');
                $resp = $responses[$fullName] ?? null;
                if ($resp instanceof ResponseInterface) {
                    try {
                        $data = $resp->toArray(false);
                    } catch (\Throwable) {
                        $data = [];
                    }
                    if ($resp->getStatusCode() >= 400) {
                        $data = [];
                    }
                } else {
                    $data = [];
                }
                if ($data === [] || !isset($data['workflow_runs']) || !is_array($data['workflow_runs'])) {
                    continue;
                }

                // group by workflow_id, keep first (most recent)
                $byWorkflow = [];
                foreach ($data['workflow_runs'] as $run) {
                    if (!is_array($run)) {
                        continue;
                    }
                    $wid = (string) ($run['workflow_id'] ?? '');
                    if ($wid === '' || isset($byWorkflow[$wid])) {
                        continue;
                    }
                    $byWorkflow[$wid] = $run;
                }
                $workflows = array_values($byWorkflow);
                usort($workflows, static function (array $a, array $b): int {
                    return strcmp((string) ($b['created_at'] ?? ''), (string) ($a['created_at'] ?? ''));
                });
                $workflows = array_slice($workflows, 0, 3);

                $runs = [];
                foreach ($workflows as $w) {
                    $createdAt = (string) ($w['created_at'] ?? '');
                    try {
                        $dt = new \DateTimeImmutable($createdAt);
                        $createdAtIso = $dt->format(DATE_ATOM);
                    } catch (\Throwable) {
                        $createdAtIso = $createdAt;
                    }
                    $runs[] = [
                        'workflowId' => (int) ($w['workflow_id'] ?? 0),
                        'name' => (string) ($w['name'] ?? ''),
                        'status' => (string) ($w['status'] ?? ''),
                        'conclusion' => $w['conclusion'] ?? null,
                        'htmlUrl' => (string) ($w['html_url'] ?? ''),
                        'createdAtIso' => $createdAtIso,
                        'runNumber' => (int) ($w['run_number'] ?? 0),
                    ];
                }

                // aggregated status
                $status = 'none';
                $hasRunning = false;
                $hasFailure = false;
                $hasSuccess = false;
                $hasCancelled = false;
                foreach ($runs as $run) {
                    $st = (string) ($run['status'] ?? '');
                    $conc = $run['conclusion'];
                    if (in_array($st, ['in_progress', 'queued', 'waiting', 'pending'], true)) {
                        $hasRunning = true;
                    }
                    if ($conc === 'failure') {
                        $hasFailure = true;
                    }
                    if ($conc === 'success') {
                        $hasSuccess = true;
                    }
                    if ($conc === 'cancelled') {
                        $hasCancelled = true;
                    }
                }
                if ($hasRunning) {
                    $status = 'in_progress';
                } elseif ($hasFailure) {
                    $status = 'failure';
                } elseif ($runs !== [] && !$hasSuccess && $hasCancelled) {
                    $status = 'cancelled';
                } elseif ($hasSuccess) {
                    $status = 'success';
                } else {
                    $status = 'none';
                }

                $failingWorkflowName = null;
                foreach ($runs as $run) {
                    if (($run['conclusion'] ?? null) === 'failure') {
                        $failingWorkflowName = $run['name'];
                        break;
                    }
                }

                $lastRunAtIso = null;
                foreach ($runs as $run) {
                    if ($lastRunAtIso === null || strcmp($run['createdAtIso'], $lastRunAtIso) > 0) {
                        $lastRunAtIso = $run['createdAtIso'];
                    }
                }

                $repos[] = [
                    'fullName' => $fullName,
                    'defaultBranch' => $defaultBranch,
                    'htmlUrl' => (string) ($r['htmlUrl'] ?? ''),
                    'status' => $status,
                    'failingWorkflowName' => $failingWorkflowName,
                    'lastRunAtIso' => $lastRunAtIso,
                    'runsUrl' => 'https://github.com/' . $fullName . '/actions',
                    'runs' => $runs,
                ];
            }
        }

        $statusOrder = ['failure' => 0, 'in_progress' => 1, 'cancelled' => 2, 'success' => 3, 'none' => 4];
        usort($repos, static function (array $a, array $b) use ($statusOrder): int {
            $sa = $statusOrder[$a['status']] ?? 9;
            $sb = $statusOrder[$b['status']] ?? 9;
            if ($sa !== $sb) {
                return $sa <=> $sb;
            }
            return strcmp($a['fullName'], $b['fullName']);
        });

        $failingCount = 0;
        $runningCount = 0;
        $successCount = 0;
        foreach ($repos as $r) {
            if ($r['status'] === 'failure') {
                ++$failingCount;
            } elseif ($r['status'] === 'in_progress') {
                ++$runningCount;
            } elseif ($r['status'] === 'success') {
                ++$successCount;
            }
        }

        return [
            'configured' => true,
            'totalRepos' => count($selected),
            'failingCount' => $failingCount,
            'runningCount' => $runningCount,
            'successCount' => $successCount,
            'repos' => $repos,
        ];
    }
}
