<?php

declare(strict_types=1);

namespace App\Widget;

final class WidgetMetadata
{
    public const ORDER = [
        'gmail',
        'calendar',
        'github_issues',
        'github_actions',
        'github_repos',
        'github_stars',
        'github_releases',
        'github_commits',
        'github_security',
        'weather',
        'jellyfin',
        'librariesio',
        'free_games',
        'jellyfin_last',
        'steam',
    ];

    public const DEFAULT_INTERVALS = [
        'gmail' => 120,
        'calendar' => 300,
        'github_issues' => 120,
        'github_actions' => 300,
        'github_repos' => 300,
        'github_stars' => 300,
        'github_releases' => 300,
        'github_commits' => 300,
        'github_security' => 3600,
        'weather' => 900,
        'jellyfin' => 120,
        'librariesio' => 3600,
        'free_games' => 3600,
        'jellyfin_last' => 120,
        'steam' => 3600,
    ];

    public const TITLES = [
        'gmail' => 'Messages Gmail non lus',
        'calendar' => 'Agenda du jour & jours fériés',
        'github_issues' => 'Issues & Pull Requests GitHub',
        'github_actions' => 'GitHub Actions',
        'github_repos' => 'GitHub — Dépôts (issues/PR)',
        'github_stars' => 'GitHub — Stars',
        'github_releases' => 'GitHub — Releases',
        'github_commits' => 'GitHub — Commits récents',
        'github_security' => 'GitHub — Security advisories',
        'weather' => 'Météo & qualité de l\'air',
        'jellyfin' => 'Statistiques Jellyfin',
        'librariesio' => 'Versions de dépendances',
        'free_games' => 'Jeux gratuits & promos PC',
        'jellyfin_last' => 'Jellyfin — Dernier visionnage',
        'steam' => 'Steam — Bibliothèque',
    ];

    public static function isValidId(string $id): bool
    {
        return in_array($id, self::ORDER, true);
    }
}
