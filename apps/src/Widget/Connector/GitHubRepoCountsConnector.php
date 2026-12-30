<?php

declare(strict_types=1);

namespace App\Widget\Connector;

use App\GitHub\GitHubApiException;
use App\GitHub\GitHubClient;
use App\Settings\SettingsService;

final class GitHubRepoCountsConnector implements \App\Widget\WidgetConnectorInterface
{
    public function __construct(
        private readonly GitHubClient $github,
        private readonly SettingsService $settings,
    ) {
    }

    public static function widgetId(): string
    {
        return 'github_repos';
    }

    public function fetch(): array
    {
        if (!$this->github->isConfigured()) {
            return ['configured' => false, 'repos' => []];
        }

        $repos = $this->github->listRepos();
        $partialError = null;
        $items = [];

        foreach ($repos as $repo) {
            if (!is_array($repo)) {
                continue;
            }
            $fullName = (string) ($repo['fullName'] ?? '');
            if ($fullName === '') {
                continue;
            }
            $totalOpen = (int) ($repo['openIssuesCount'] ?? 0);
            $prCount = 0;
            try {
                $prCount = $this->github->countOpenPullRequests($fullName);
            } catch (GitHubApiException $e) {
                $prCount = 0;
                if ($partialError === null) {
                    $partialError = $e->getMessage();
                }
            }
            $issueCount = $totalOpen - $prCount;
            if ($issueCount < 0) {
                $issueCount = 0;
            }
            $items[] = [
                'fullName' => $fullName,
                'htmlUrl' => (string) ($repo['htmlUrl'] ?? ''),
                'private' => (bool) ($repo['private'] ?? false),
                'openIssues' => $issueCount,
                'openPulls' => $prCount,
                'openTotal' => $totalOpen,
            ];
        }

        usort($items, static function (array $a, array $b): int {
            $cmp = $b['openTotal'] <=> $a['openTotal'];
            return $cmp !== 0 ? $cmp : strcmp($a['fullName'], $b['fullName']);
        });

        $result = [
            'configured' => true,
            'repos' => $items,
            'totalRepos' => count($items),
        ];
        if ($partialError !== null) {
            $result['_partialError'] = $partialError;
        }
        return $result;
    }
}