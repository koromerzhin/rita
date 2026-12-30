<?php
declare(strict_types=1);

namespace App\Widget\Connector;

use App\GitHub\GitHubApiException;
use App\GitHub\GitHubClient;
use App\Settings\SettingsService;

final class GitHubIssuesConnector implements \App\Widget\WidgetConnectorInterface
{
    public function __construct(
        private readonly GitHubClient $github,
        private readonly SettingsService $settings,
    ) {
    }

    public static function widgetId(): string
    {
        return 'github_issues';
    }

    public function fetch(): array
    {
        if (!$this->github->isConfigured()) {
            return ['configured' => false, 'items' => []];
        }

        $login = $this->github->getUserLogin();
        $owners = array_map('strtolower', array_merge([$login], $this->github->getOrgLogins()));
        $ownersMap = array_flip($owners);

        $excludeArchived = (bool) ($this->settings->getConfig()['excludeArchived'] ?? true);
        $suffix = $excludeArchived ? ' -archived:true' : '';

        $queries = [
            'is:open is:issue involves:' . $login . $suffix,
            'is:open is:pr involves:' . $login . $suffix,
            'is:open is:pr review-requested:' . $login . $suffix,
        ];

        $searches = [];
        $lastEx = null;
        foreach ($queries as $q) {
            try {
                $res = $this->github->get('/search/issues', [
                    'q' => $q,
                    'per_page' => 30,
                    'sort' => 'updated',
                    'order' => 'desc',
                ]);
                $searches[] = is_array($res['items'] ?? null) ? $res['items'] : [];
                $lastEx = null;
            } catch (GitHubApiException $e) {
                $searches[] = null;
                if ($lastEx === null) {
                    $lastEx = $e;
                }
            }
        }

        $anySuccess = false;
        foreach ($searches as $s) {
            if (is_array($s)) {
                $anySuccess = true;
                break;
            }
        }
        if (!$anySuccess && $lastEx !== null) {
            throw $lastEx;
        }

        $filter = $this->settings->getConfig()['issuesRepoFilter'] ?? ['mode' => 'all', 'repos' => []];
        $filterMode = is_array($filter) ? (string) ($filter['mode'] ?? 'all') : 'all';
        $filterRepos = is_array($filter['repos'] ?? null)
            ? array_map('strtolower', array_map('strval', $filter['repos']))
            : [];

        $seen = [];
        $items = [];

        foreach ($searches as $idx => $batch) {
            if (!is_array($batch)) {
                continue;
            }
            $reviewRequestedQuery = ($idx === 2);
            foreach ($batch as $raw) {
                if (!is_array($raw)) {
                    continue;
                }
                $repoUrl = (string) ($raw['repository_url'] ?? '');
                if (!preg_match('#/repos/([^/]+)/([^/]+)$#', $repoUrl, $m)) {
                    continue;
                }
                $owner = $m[1];
                $repo = $m[2];
                $repoFullName = $owner . '/' . $repo;
                if (!isset($ownersMap[strtolower($owner)])) {
                    continue;
                }
                if ($filterMode === 'selected' && !in_array(strtolower($repoFullName), $filterRepos, true)) {
                    continue;
                }

                $number = (int) ($raw['number'] ?? 0);
                $key = $repoUrl . '#' . $number;
                if (isset($seen[$key])) {
                    // merge review-requested flag if now found via query 3
                    if ($reviewRequestedQuery) {
                        $seen[$key]['isReviewRequested'] = true;
                    }
                    continue;
                }

                $isPr = isset($raw['pull_request']) && is_array($raw['pull_request']);
                $labels = [];
                foreach (($raw['labels'] ?? []) as $lbl) {
                    if (is_array($lbl)) {
                        $labels[] = [
                            'name' => (string) ($lbl['name'] ?? ''),
                            'color' => (string) ($lbl['color'] ?? ''),
                        ];
                    }
                }

                $requestedReviewers = [];
                foreach (($raw['requested_reviewers'] ?? []) as $rr) {
                    if (is_array($rr) && isset($rr['login'])) {
                        $requestedReviewers[] = (string) $rr['login'];
                    }
                }
                $isReviewRequested = $reviewRequestedQuery
                    || in_array($login, $requestedReviewers, true);

                $updatedAt = (string) ($raw['updated_at'] ?? '');
                try {
                    $dt = new \DateTimeImmutable($updatedAt);
                    $updatedAtIso = $dt->format(DATE_ATOM);
                } catch (\Throwable) {
                    $updatedAtIso = $updatedAt;
                }

                $item = [
                    'type' => $isPr ? 'pr' : 'issue',
                    'repoFullName' => $repoFullName,
                    'number' => $number,
                    'title' => (string) ($raw['title'] ?? ''),
                    'htmlUrl' => (string) ($raw['html_url'] ?? ''),
                    'authorLogin' => (string) ($raw['user']['login'] ?? ''),
                    'labels' => $labels,
                    'assigneesCount' => count($raw['assignees'] ?? []),
                    'isReviewRequested' => $isReviewRequested,
                    'updatedAtIso' => $updatedAtIso,
                    'draft' => (bool) ($raw['draft'] ?? false),
                    'comments' => (int) ($raw['comments'] ?? 0),
                ];
                $seen[$key] = $item;
                $items[] = $item;
            }
        }

        // re-apply review-requested merge flags (items already stored in $items; fix by key)
        // Rebuild items ensuring isReviewRequested reflects merged flags above (already set in $seen)
        $items = array_values($seen);

        usort($items, static function (array $a, array $b): int {
            if ($a['isReviewRequested'] !== $b['isReviewRequested']) {
                return $a['isReviewRequested'] ? -1 : 1;
            }
            return strcmp($b['updatedAtIso'], $a['updatedAtIso']);
        });

        if (count($items) > 30) {
            $items = array_slice($items, 0, 30);
        }

        return ['configured' => true, 'items' => $items];
    }
}
