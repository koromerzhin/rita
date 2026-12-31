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
        'github_dependabot',
        'github_code_scanning',
        'github_secret_scanning',
        'github_tags_branches',
        'weather',
        'jellyfin',
        'librariesio',
        'free_games',
        'jellyfin_last',
        'steam',
        'calendar_full',
        'roblox',
        'retroachievements',
        'contacts',
        'contacts_list',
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
        'github_dependabot' => 3600,
        'github_code_scanning' => 3600,
        'github_secret_scanning' => 3600,
        'github_tags_branches' => 300,
        'weather' => 900,
        'jellyfin' => 120,
        'librariesio' => 3600,
        'free_games' => 3600,
        'jellyfin_last' => 120,
        'steam' => 3600,
        'calendar_full' => 3600,
        'roblox' => 300,
        'retroachievements' => 3600,
        'contacts' => 3600,
        'contacts_list' => 3600,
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
        'github_dependabot' => 'GitHub — Dependabot alerts',
        'github_code_scanning' => 'GitHub — Code scanning',
        'github_secret_scanning' => 'GitHub — Secret scanning',
        'github_tags_branches' => 'GitHub — Tags & branches',
        'weather' => 'Météo & qualité de l\'air',
        'jellyfin' => 'Statistiques Jellyfin',
        'librariesio' => 'Versions de dépendances',
        'free_games' => 'Jeux gratuits & promos PC',
        'jellyfin_last' => 'Jellyfin — Dernier visionnage',
        'steam' => 'Steam — Bibliothèque',
        'calendar_full' => 'Calendrier',
        'roblox' => 'Roblox — Compte & amis',
        'retroachievements' => 'RetroAchievements',
        'contacts' => 'Anniversaires des contacts',
        'contacts_list' => 'Liste des contacts',
    ];

    public static function isValidId(string $id): bool
    {
        return in_array($id, self::ORDER, true);
    }
}
