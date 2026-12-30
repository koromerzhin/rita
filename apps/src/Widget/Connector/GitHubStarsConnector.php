<?php

declare(strict_types=1);

namespace App\Widget\Connector;

use App\GitHub\GitHubClient;
use App\Settings\SettingsService;

final class GitHubStarsConnector implements \App\Widget\WidgetConnectorInterface
{
    public function __construct(
        private readonly GitHubClient $github,
        private readonly SettingsService $settings,
    ) {
    }

    public static function widgetId(): string
    {
        return 'github_stars';
    }

    public function fetch(): array
    {
        if (!$this->github->isConfigured()) {
            return ['configured' => false, 'repos' => []];
        }

        $repos = $this->github->listRepos();
        $items = [];
        foreach ($repos as $repo) {
            if (!is_array($repo)) {
                continue;
            }
            $fullName = (string) ($repo['fullName'] ?? '');
            if ($fullName === '') {
                continue;
            }
            $items[] = [
                'fullName' => $fullName,
                'htmlUrl' => (string) ($repo['htmlUrl'] ?? ''),
                'private' => (bool) ($repo['private'] ?? false),
                'stars' => (int) ($repo['stars'] ?? 0),
            ];
        }

        usort($items, static function (array $a, array $b): int {
            $cmp = $b['stars'] <=> $a['stars'];
            return $cmp !== 0 ? $cmp : strcmp($a['fullName'], $b['fullName']);
        });

        return [
            'configured' => true,
            'repos' => $items,
            'totalRepos' => count($items),
            'totalStars' => array_sum(array_column($items, 'stars')),
        ];
    }
}