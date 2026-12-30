<?php

declare(strict_types=1);

namespace App\Settings;

use App\Security\SecretBox;
use App\Widget\WidgetMetadata;
use Doctrine\DBAL\Connection;
use InvalidArgumentException;

final class SettingsService
{
    public const KEEP_PLACEHOLDER = '__KEEP__';

    public const SECRET_NAMES = [
        'github_token',
        'google_client_id',
        'google_client_secret',
        'google_access_token',
        'google_refresh_token',
        'google_token_expires_at',
        'jellyfin_api_key',
        'librariesio_api_key',
        'steam_api_key',
        'roblox_cookie',
        'retroachievements_api_key',
    ];

    public function __construct(
        private readonly Connection $connection,
        private readonly SecretBox $secretBox,
    ) {
    }

    public function getConfig(): array
    {
        $stored = $this->readConfigRow();

        $storedCities = is_array($stored['weatherCities'] ?? null) ? $stored['weatherCities'] : [];
        if ($storedCities === [] && is_array($stored['weatherCity'] ?? null)) {
            $storedCities = [$stored['weatherCity']];
        }
        $normCities = [];
        foreach ($storedCities as $c) {
            $n = $this->normalizeCity($c);
            if ($n !== null) {
                $normCities[] = $n;
            }
        }
        if ($normCities === []) {
            $normCities[] = $this->normalizeCity([
                'name' => 'Paris',
                'admin1' => 'Île-de-France',
                'country' => 'France',
                'latitude' => 48.8566,
                'longitude' => 2.3522,
                'timezone' => 'Europe/Paris',
            ]);
        }
        $firstCity = $normCities[0];

        $cfg = [
            'theme' => $stored['theme'] ?? 'dark',
            'weatherCity' => $firstCity,
            'weatherCities' => $normCities,
            'jellyfinUrl' => (string) ($stored['jellyfinUrl'] ?? ''),
            'steamId' => (string) ($stored['steamId'] ?? ''),
            'robloxUsername' => (string) ($stored['robloxUsername'] ?? ''),
            'retroachievementsUsername' => (string) ($stored['retroachievementsUsername'] ?? ''),
            'calendarCountry' => (string) ($stored['calendarCountry'] ?? 'FR'),
            'calendarDefaultView' => (string) ($stored['calendarDefaultView'] ?? 'dayGridMonth'),
            'calendarFirstDay' => (int) ($stored['calendarFirstDay'] ?? 1),
            'jellyfinCounts' => $this->normalizeJellyfinCounts($stored['jellyfinCounts'] ?? null) ?? ['movies' => true, 'series' => true, 'episodes' => true, 'songs' => false, 'collections' => true],
            'googleEmail' => $stored['googleEmail'] ?? null,
            'googleAccounts' => $this->normalizeGoogleAccounts($stored['googleAccounts'] ?? []),
            'issuesRepoFilter' => $this->normalizeRepoFilter($stored['issuesRepoFilter'] ?? null),
            'ciRepoFilter' => $this->normalizeRepoFilter($stored['ciRepoFilter'] ?? null),
            'ciIncludeForks' => (bool) ($stored['ciIncludeForks'] ?? false),
            'excludeArchived' => (bool) ($stored['excludeArchived'] ?? true),
            'trackedPackages' => array_values(is_array($stored['trackedPackages'] ?? null) ? $stored['trackedPackages'] : []),
            'widgets' => [],
            'views' => [],
            'dashboard' => null,
        ];

        foreach (WidgetMetadata::ORDER as $i => $id) {
            $default = ['enabled' => true, 'order' => $i + 1, 'intervalSeconds' => WidgetMetadata::DEFAULT_INTERVALS[$id]];
            $w = is_array($stored['widgets'][$id] ?? null) ? $stored['widgets'][$id] : [];
            $cfg['widgets'][$id] = [
                'enabled' => (bool) ($w['enabled'] ?? $default['enabled']),
                'order' => (int) ($w['order'] ?? $default['order']),
                'intervalSeconds' => (int) ($w['intervalSeconds'] ?? $default['intervalSeconds']),
            ];
        }

        $storedViews = is_array($stored['views'] ?? null) ? $stored['views'] : null;
        $cfg['views'] = $storedViews === null ? $this->defaultViews() : $this->normalizeViews($storedViews);

        $cfg['dashboard'] = is_array($stored['dashboard'] ?? null) ? $this->normalizeDashboard($stored['dashboard']) : null;

        return $cfg;
    }

    public function getPublic(): array
    {
        $rows = $this->connection->fetchFirstColumn("SELECT setting_key FROM settings WHERE setting_key LIKE 'secret.%'");
        $configured = array_flip(array_map(static fn (string $k): string => substr($k, 7), $rows));

        $secrets = [];
        foreach (self::SECRET_NAMES as $name) {
            $secrets[$name] = ['configured' => isset($configured[$name])];
        }

        return array_merge($this->getConfig(), ['secrets' => $secrets]);
    }

    public function update(array $input): array
    {
        $cfg = $this->getConfig();

        if (array_key_exists('theme', $input)) {
            if (!in_array($input['theme'], ['dark', 'light'], true)) {
                throw new InvalidArgumentException('theme doit valoir "dark" ou "light".');
            }
            $cfg['theme'] = $input['theme'];
        }

        if (array_key_exists('weatherCities', $input)) {
            $cities = $input['weatherCities'];
            if (!is_array($cities)) {
                throw new InvalidArgumentException('weatherCities doit être un tableau.');
            }
            $norm = [];
            foreach ($cities as $w) {
                $n = $this->normalizeCity($w);
                if ($n === null) {
                    throw new InvalidArgumentException('weatherCities invalide (name, latitude, longitude, timezone requis).');
                }
                $norm[] = $n;
            }
            if (count($norm) > 6) {
                throw new InvalidArgumentException('Au plus 6 villes météo.');
            }
            $cfg['weatherCities'] = $norm === [] ? $cfg['weatherCities'] : $norm;
            $cfg['weatherCity'] = $cfg['weatherCities'][0];
        }

        if (array_key_exists('weatherCity', $input)) {
            $w = $input['weatherCity'];
            if (!is_array($w)
                || !is_string($w['name'] ?? null) || trim($w['name']) === ''
                || !is_numeric($w['latitude'] ?? null)
                || !is_numeric($w['longitude'] ?? null)
                || !is_string($w['timezone'] ?? null) || trim($w['timezone']) === ''
            ) {
                throw new InvalidArgumentException('weatherCity invalide (name, latitude, longitude, timezone requis).');
            }
            $city = [
                'name' => trim($w['name']),
                'admin1' => is_string($w['admin1'] ?? null) ? $w['admin1'] : '',
                'country' => is_string($w['country'] ?? null) ? $w['country'] : '',
                'latitude' => (float) $w['latitude'],
                'longitude' => (float) $w['longitude'],
                'timezone' => trim($w['timezone']),
            ];
            $cfg['weatherCity'] = $city;
            // keep list in sync when single city used
            if (empty($cfg['weatherCities'])) {
                $cfg['weatherCities'] = [$city];
            }
        }

        if (array_key_exists('jellyfinUrl', $input)) {
            if (!is_string($input['jellyfinUrl'])) {
                throw new InvalidArgumentException('jellyfinUrl doit être une chaîne.');
            }
            $url = trim($input['jellyfinUrl']);
            if ($url !== '' && !preg_match('#^https?://#i', $url)) {
                $url = 'http://' . $url;
            }
            $cfg['jellyfinUrl'] = rtrim($url, '/');
        }

        if (array_key_exists('jellyfinCounts', $input)) {
            $cfg['jellyfinCounts'] = $this->normalizeJellyfinCounts($input['jellyfinCounts']);
            if ($cfg['jellyfinCounts'] === null) {
                throw new InvalidArgumentException('jellyfinCounts invalide.');
            }
        }

        if (array_key_exists('steamId', $input)) {
            if (!is_string($input['steamId'])) {
                throw new InvalidArgumentException('steamId doit être une chaîne.');
            }
            $cfg['steamId'] = trim($input['steamId']);
        }

        if (array_key_exists('robloxUsername', $input)) {
            if (!is_string($input['robloxUsername'])) {
                throw new InvalidArgumentException('robloxUsername doit être une chaîne.');
            }
            $cfg['robloxUsername'] = trim($input['robloxUsername']);
        }

        if (array_key_exists('retroachievementsUsername', $input)) {
            if (!is_string($input['retroachievementsUsername'])) {
                throw new InvalidArgumentException('retroachievementsUsername doit être une chaîne.');
            }
            $cfg['retroachievementsUsername'] = trim($input['retroachievementsUsername']);
        }
        if (array_key_exists('calendarCountry', $input)) {
            if (!is_string($input['calendarCountry']) || !preg_match('/^[A-Z]{2}$/', $input['calendarCountry'])) {
                throw new InvalidArgumentException('calendarCountry invalide (code pays ISO 2 lettres).');
            }
            $cfg['calendarCountry'] = strtoupper($input['calendarCountry']);
        }

        if (array_key_exists('calendarDefaultView', $input)) {
            if (!is_string($input['calendarDefaultView']) || !in_array($input['calendarDefaultView'], ['dayGridMonth', 'timeGridWeek', 'timeGridDay', 'listWeek'], true)) {
                throw new InvalidArgumentException('calendarDefaultView invalide.');
            }
            $cfg['calendarDefaultView'] = $input['calendarDefaultView'];
        }

        if (array_key_exists('calendarFirstDay', $input)) {
            if (!is_int($input['calendarFirstDay']) || $input['calendarFirstDay'] < 0 || $input['calendarFirstDay'] > 6) {
                throw new InvalidArgumentException('calendarFirstDay invalide (0 à 6).');
            }
            $cfg['calendarFirstDay'] = $input['calendarFirstDay'];
        }

        if (array_key_exists('googleEmail', $input)) {
            if ($input['googleEmail'] !== null && !is_string($input['googleEmail'])) {
                throw new InvalidArgumentException('googleEmail invalide.');
            }
            $cfg['googleEmail'] = $input['googleEmail'];
        }

        if (array_key_exists('googleAccounts', $input)) {
            if (!is_array($input['googleAccounts'])) {
                throw new InvalidArgumentException('googleAccounts doit être un tableau.');
            }
            $cfg['googleAccounts'] = $this->normalizeGoogleAccounts($input['googleAccounts']);
        }

        foreach (['issuesRepoFilter', 'ciRepoFilter'] as $key) {
            if (array_key_exists($key, $input)) {
                $cfg[$key] = $this->validateRepoFilter($input[$key], $key);
            }
        }

        foreach (['ciIncludeForks', 'excludeArchived'] as $key) {
            if (array_key_exists($key, $input)) {
                if (!is_bool($input[$key])) {
                    throw new InvalidArgumentException("$key doit être un booléen.");
                }
                $cfg[$key] = $input[$key];
            }
        }

        if (array_key_exists('trackedPackages', $input)) {
            $pkgs = $input['trackedPackages'];
            if (!is_array($pkgs) || count($pkgs) > 100) {
                throw new InvalidArgumentException('trackedPackages doit contenir au plus 100 packages.');
            }
            $dedup = [];
            foreach ($pkgs as $pkg) {
                if (!is_array($pkg) || !is_string($pkg['platform'] ?? null) || trim($pkg['platform']) === ''
                    || !is_string($pkg['name'] ?? null) || trim($pkg['name']) === ''
                ) {
                    throw new InvalidArgumentException('Chaque package doit avoir platform et name non vides.');
                }
                $norm = ['platform' => trim($pkg['platform']), 'name' => trim($pkg['name'])];
                $dedup[$norm['platform'] . '/' . $norm['name']] = $norm;
            }
            $cfg['trackedPackages'] = array_values($dedup);
        }

        if (array_key_exists('widgets', $input)) {
            if (!is_array($input['widgets'])) {
                throw new InvalidArgumentException('widgets doit être une map.');
            }
            foreach ($input['widgets'] as $id => $w) {
                if (!is_string($id) || !WidgetMetadata::isValidId($id) || !is_array($w)) {
                    throw new InvalidArgumentException("Widget inconnu : " . (string) $id);
                }
                $cur = $cfg['widgets'][$id];
                if (array_key_exists('enabled', $w)) {
                    if (!is_bool($w['enabled'])) {
                        throw new InvalidArgumentException("widgets.$id.enabled doit être un booléen.");
                    }
                    $cur['enabled'] = $w['enabled'];
                }
                if (array_key_exists('order', $w)) {
                    if (!is_int($w['order']) || $w['order'] < 1) {
                        throw new InvalidArgumentException("widgets.$id.order doit être un entier >= 1.");
                    }
                    $cur['order'] = $w['order'];
                }
                if (array_key_exists('intervalSeconds', $w)) {
                    if (!is_int($w['intervalSeconds']) || $w['intervalSeconds'] < 60 || $w['intervalSeconds'] > 86400) {
                        throw new InvalidArgumentException("widgets.$id.intervalSeconds doit être entre 60 et 86400 secondes.");
                    }
                    $cur['intervalSeconds'] = $w['intervalSeconds'];
                }
                $cfg['widgets'][$id] = $cur;
            }
        }

        if (array_key_exists('views', $input)) {
            if (!is_array($input['views'])) {
                throw new InvalidArgumentException('views doit être une liste.');
            }
            if (count($input['views']) > 50) {
                throw new InvalidArgumentException('Au plus 50 vues.');
            }
            $normalized = [];
            $slugs = [];
            $ids = [];
            foreach ($input['views'] as $view) {
                if (!is_array($view)) {
                    throw new InvalidArgumentException('Vue invalide.');
                }
                $id = trim((string) ($view['id'] ?? ''));
                if ($id === '') {
                    $id = bin2hex(random_bytes(8));
                }
                if (strlen($id) > 64 || isset($ids[$id])) {
                    throw new InvalidArgumentException('Identifiant de vue invalide ou dupliqué.');
                }
                $ids[$id] = true;

                $name = trim((string) ($view['name'] ?? ''));
                if ($name === '' || mb_strlen($name) > 80) {
                    throw new InvalidArgumentException('Nom de vue invalide.');
                }

                $slug = trim((string) ($view['slug'] ?? ''));
                if ($slug === '' || mb_strlen($slug) > 64 || !preg_match('/^[a-z0-9][a-z0-9-]*$/i', $slug)) {
                    throw new InvalidArgumentException('Slug de vue invalide.');
                }
                $slugLower = strtolower($slug);
                if (in_array($slugLower, ['reglages', 'api', 'assets', 'build'], true) || isset($slugs[$slugLower])) {
                    throw new InvalidArgumentException('Slug de vue réservé ou dupliqué.');
                }
                $slugs[$slugLower] = true;

                $widgets = [];
                if (array_key_exists('widgets', $view) && !is_array($view['widgets'])) {
                    throw new InvalidArgumentException('widgets de vue invalide.');
                }
                foreach (is_array($view['widgets'] ?? null) ? $view['widgets'] : [] as $widgetId) {
                    if (!is_string($widgetId) || !WidgetMetadata::isValidId($widgetId)) {
                        throw new InvalidArgumentException('Widget de vue inconnu : ' . (string) $widgetId);
                    }
                    if (!in_array($widgetId, $widgets, true)) {
                        $widgets[] = $widgetId;
                    }
                }

                $columns = null;
                if (array_key_exists('columns', $view)) {
                    if (!is_int($view['columns']) || $view['columns'] < 1 || $view['columns'] > 12) {
                        throw new InvalidArgumentException('columns de vue invalide.');
                    }
                    $columns = $view['columns'];
                }
                $rows = null;
                if (array_key_exists('rows', $view)) {
                    if (!is_int($view['rows']) || $view['rows'] < 1 || $view['rows'] > 12) {
                        throw new InvalidArgumentException('rows de vue invalide.');
                    }
                    $rows = $view['rows'];
                }

                $layout = [];
                if (array_key_exists('layout', $view)) {
                    if (!is_array($view['layout'])) {
                        throw new InvalidArgumentException('layout de vue invalide.');
                    }
                    $seen = [];
                    foreach ($view['layout'] as $item) {
                        if (!is_array($item)) {
                            throw new InvalidArgumentException('Élément de layout invalide.');
                        }
                        $widgetId = trim((string) ($item['widget'] ?? ''));
                        if (!WidgetMetadata::isValidId($widgetId)) {
                            throw new InvalidArgumentException('Widget de layout inconnu : ' . $widgetId);
                        }
                        $part = array_key_exists('part', $item) ? trim((string) $item['part']) : '';
                        if ($widgetId === 'jellyfin' && $part === 'sessions') {
                            $part = 'playing';
                        }
                        if ($widgetId === 'steam' && $part === 'stats') {
                            $part = '';
                        }
                        if ($part !== '' && !self::validWidgetPart($widgetId, $part)) {
                            throw new InvalidArgumentException('Partie de widget invalide : ' . $part);
                        }
                        if ($part === '') {
                            $part = null;
                        }
                        $seenKey = $widgetId . ':' . ($part ?? '');
                        if (isset($seen[$seenKey])) {
                            throw new InvalidArgumentException('Widget dupliqué dans le layout.');
                        }
                        $seen[$seenKey] = true;
                        $colSpan = array_key_exists('colSpan', $item) ? $item['colSpan'] : 1;
                        $rowSpan = array_key_exists('rowSpan', $item) ? $item['rowSpan'] : 1;
                        $colStart = array_key_exists('colStart', $item) ? $item['colStart'] : null;
                        $rowStart = array_key_exists('rowStart', $item) ? $item['rowStart'] : null;
                        if (!is_int($colSpan) || $colSpan < 1 || $colSpan > 12) {
                            throw new InvalidArgumentException('colSpan invalide.');
                        }
                        if (!is_int($rowSpan) || $rowSpan < 1 || $rowSpan > 12) {
                            throw new InvalidArgumentException('rowSpan invalide.');
                        }
                        if ($colStart !== null && (!is_int($colStart) || $colStart < 1 || $colStart > 12)) {
                            throw new InvalidArgumentException('colStart invalide.');
                        }
                        if ($rowStart !== null && (!is_int($rowStart) || $rowStart < 1 || $rowStart > 12)) {
                            throw new InvalidArgumentException('rowStart invalide.');
                        }
                        if ($columns !== null && $colStart !== null && $colStart + $colSpan - 1 > $columns) {
                            throw new InvalidArgumentException('colStart/colSpan hors grille.');
                        }
                        if ($rows !== null && $rowStart !== null && $rowStart + $rowSpan - 1 > $rows) {
                            throw new InvalidArgumentException('rowStart/rowSpan hors grille.');
                        }
                        $entry = ['widget' => $widgetId, 'colSpan' => $colSpan, 'rowSpan' => $rowSpan];
                        if ($part !== null) {
                            $entry['part'] = $part;
                        }
                        if ($colStart !== null) {
                            $entry['colStart'] = $colStart;
                        }
                        if ($rowStart !== null) {
                            $entry['rowStart'] = $rowStart;
                        }
                        $layout[] = $entry;
                    }
                }

                if ($layout !== []) {
                    if ($columns === null) {
                        $columns = 3;
                    }
                    if ($rows === null) {
                        $rows = 2;
                    }
                    $widgets = array_values(array_unique(array_column($layout, 'widget')));
                }

                if ($widgets === []) {
                    throw new InvalidArgumentException('Une vue doit contenir au moins une carte.');
                }

                $normalizedView = [
                    'id' => $id,
                    'name' => $name,
                    'slug' => $slug,
                    'widgets' => $widgets,
                ];
                if ($columns !== null) {
                    $normalizedView['columns'] = $columns;
                }
                if ($rows !== null) {
                    $normalizedView['rows'] = $rows;
                }
                if ($layout !== []) {
                    $normalizedView['layout'] = $layout;
                }
                $normalized[] = $normalizedView;
            }
            $cfg['views'] = $normalized;
        }

        if (array_key_exists('dashboard', $input)) {
            $d = $input['dashboard'];
            if ($d === null) {
                $cfg['dashboard'] = null;
            } elseif (!is_array($d)) {
                throw new InvalidArgumentException('dashboard invalide.');
            } else {
                $columns = null;
                if (array_key_exists('columns', $d)) {
                    if (!is_int($d['columns']) || $d['columns'] < 1 || $d['columns'] > 12) {
                        throw new InvalidArgumentException('columns dashboard invalide.');
                    }
                    $columns = $d['columns'];
                }
                $rows = null;
                if (array_key_exists('rows', $d)) {
                    if (!is_int($d['rows']) || $d['rows'] < 1 || $d['rows'] > 12) {
                        throw new InvalidArgumentException('rows dashboard invalide.');
                    }
                    $rows = $d['rows'];
                }
                $layout = [];
                if (array_key_exists('layout', $d)) {
                    if (!is_array($d['layout'])) {
                        throw new InvalidArgumentException('layout dashboard invalide.');
                    }
                    $seen = [];
                    foreach ($d['layout'] as $item) {
                        if (!is_array($item)) {
                            throw new InvalidArgumentException('Élément de layout dashboard invalide.');
                        }
                        $widgetId = trim((string) ($item['widget'] ?? ''));
                        if (!WidgetMetadata::isValidId($widgetId)) {
                            throw new InvalidArgumentException('Widget dashboard inconnu : ' . $widgetId);
                        }
                        $part = array_key_exists('part', $item) ? trim((string) $item['part']) : '';
                        if ($widgetId === 'jellyfin' && $part === 'sessions') {
                            $part = 'playing';
                        }
                        if ($widgetId === 'steam' && $part === 'stats') {
                            $part = '';
                        }
                        if ($part !== '' && !self::validWidgetPart($widgetId, $part)) {
                            throw new InvalidArgumentException('Partie de widget dashboard invalide : ' . $part);
                        }
                        if ($part === '') {
                            $part = null;
                        }
                        $seenKey = $widgetId . ':' . ($part ?? '');
                        if (isset($seen[$seenKey])) {
                            throw new InvalidArgumentException('Widget dupliqué dans le dashboard.');
                        }
                        $seen[$seenKey] = true;
                        $colSpan = array_key_exists('colSpan', $item) ? $item['colSpan'] : 1;
                        $rowSpan = array_key_exists('rowSpan', $item) ? $item['rowSpan'] : 1;
                        $colStart = array_key_exists('colStart', $item) ? $item['colStart'] : null;
                        $rowStart = array_key_exists('rowStart', $item) ? $item['rowStart'] : null;
                        if (!is_int($colSpan) || $colSpan < 1 || $colSpan > 12) {
                            throw new InvalidArgumentException('colSpan dashboard invalide.');
                        }
                        if (!is_int($rowSpan) || $rowSpan < 1 || $rowSpan > 12) {
                            throw new InvalidArgumentException('rowSpan dashboard invalide.');
                        }
                        if ($colStart !== null && (!is_int($colStart) || $colStart < 1 || $colStart > 12)) {
                            throw new InvalidArgumentException('colStart dashboard invalide.');
                        }
                        if ($rowStart !== null && (!is_int($rowStart) || $rowStart < 1 || $rowStart > 12)) {
                            throw new InvalidArgumentException('rowStart dashboard invalide.');
                        }
                        if ($columns !== null && $colStart !== null && $colStart + $colSpan - 1 > $columns) {
                            throw new InvalidArgumentException('colStart/colSpan dashboard hors grille.');
                        }
                        if ($rows !== null && $rowStart !== null && $rowStart + $rowSpan - 1 > $rows) {
                            throw new InvalidArgumentException('rowStart/rowSpan dashboard hors grille.');
                        }
                        $entry = ['widget' => $widgetId, 'colSpan' => $colSpan, 'rowSpan' => $rowSpan];
                        if ($part !== null) {
                            $entry['part'] = $part;
                        }
                        if ($colStart !== null) {
                            $entry['colStart'] = $colStart;
                        }
                        if ($rowStart !== null) {
                            $entry['rowStart'] = $rowStart;
                        }
                        $layout[] = $entry;
                    }
                }
                if ($layout !== []) {
                    if ($columns === null) {
                        $columns = 3;
                    }
                    if ($rows === null) {
                        $rows = 2;
                    }
                    $widgets = array_values(array_unique(array_column($layout, 'widget')));
                    $cfg['dashboard'] = ['columns' => $columns, 'rows' => $rows, 'layout' => $layout, 'widgets' => $widgets];
                } else {
                    $cfg['dashboard'] = null;
                }
            }
        }

        $secrets = is_array($input['secrets'] ?? null) ? $input['secrets'] : [];
        foreach (self::SECRET_NAMES as $name) {
            if (array_key_exists($name, $input)) {
                $secrets[$name] = $input[$name];
            }
        }
        $this->setSecrets($secrets);

        if (isset($input['clearSecrets']) && is_array($input['clearSecrets'])) {
            $this->clearSecrets($input['clearSecrets']);
        }

        $this->writeConfigRow($cfg);

        return $this->getPublic();
    }

    private function normalizeJellyfinCounts(mixed $value): ?array
    {
        $defaults = ['movies' => true, 'series' => true, 'episodes' => true, 'songs' => false, 'collections' => true];
        if (!is_array($value)) {
            return $defaults;
        }
        $out = $defaults;
        foreach (array_keys($defaults) as $key) {
            if (array_key_exists($key, $value)) {
                if (!is_bool($value[$key])) {
                     return null;
                }
                $out[$key] = $value[$key];
            }
        }
        return $out === [] ? $defaults : $out;
    }

    public function setSecrets(array $values): void
    {
        foreach (self::SECRET_NAMES as $name) {
            if (!array_key_exists($name, $values)) {
                continue;
            }
            $val = $values[$name];
            if ($val === null || $val === '' || $val === self::KEEP_PLACEHOLDER) {
                continue;
            }
            if (!is_string($val) && !is_int($val)) {
                throw new InvalidArgumentException("Secret $name invalide.");
            }
            $this->upsertRow('secret.' . $name, $this->secretBox->encrypt((string) $val));
        }
    }

    public function clearSecrets(array $names): void
    {
        foreach ($names as $name) {
            if (is_string($name) && in_array($name, self::SECRET_NAMES, true)) {
                $this->connection->delete('settings', ['setting_key' => 'secret.' . $name]);
            }
        }
    }

    public function getSecret(string $name): ?string
    {
        $val = $this->connection->fetchOne('SELECT value FROM settings WHERE setting_key = ?', ['secret.' . $name]);
        if ($val === false || $val === null) {
            return null;
        }

        try {
            return $this->secretBox->decrypt((string) $val);
        } catch (\RuntimeException) {
            return null;
        }
    }

    private function readConfigRow(): array
    {
        $json = $this->connection->fetchOne('SELECT value FROM settings WHERE setting_key = ?', ['config']);
        if (!is_string($json) || $json === '') {
            return [];
        }
        $data = json_decode($json, true);

        return is_array($data) ? $data : [];
    }

    private function writeConfigRow(array $cfg): void
    {
        $this->upsertRow('config', json_encode($cfg, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR));
    }

    private function upsertRow(string $key, string $value): void
    {
        $now = new \DateTimeImmutable('now', new \DateTimeZone('UTC'));
        $exists = $this->connection->fetchOne('SELECT setting_key FROM settings WHERE setting_key = ?', [$key]) !== false;
        if ($exists) {
            $this->connection->update('settings', ['value' => $value, 'updated_at' => $now->format('Y-m-d H:i:s')], ['setting_key' => $key]);
        } else {
            $this->connection->insert('settings', [
                'setting_key' => $key,
                'value' => $value,
                'updated_at' => $now->format('Y-m-d H:i:s'),
            ]);
        }
    }

    private function validateRepoFilter(mixed $f, string $key): array
    {
        if (!is_array($f) || !in_array($f['mode'] ?? null, ['all', 'selected'], true)) {
            throw new InvalidArgumentException("$key.mode doit valoir 'all' ou 'selected'.");
        }
        $repos = $f['repos'] ?? [];
        if (!is_array($repos)) {
            throw new InvalidArgumentException("$key.repos doit être une liste.");
        }
        $clean = [];
        foreach ($repos as $r) {
            if (!is_string($r) || trim($r) === '') {
                throw new InvalidArgumentException("$key.repos ne contient que des chaînes.");
            }
            $clean[trim($r)] = trim($r);
        }

        return ['mode' => $f['mode'], 'repos' => array_values($clean)];
    }

    private function defaultViews(): array
    {
        return [
            ['id' => 'github', 'name' => 'GitHub', 'slug' => 'github', 'widgets' => ['github_issues', 'github_actions', 'github_repos', 'github_stars']],
            ['id' => 'medias', 'name' => 'Médias', 'slug' => 'medias', 'widgets' => ['jellyfin', 'jellyfin_last']],
            ['id' => 'jeux', 'name' => 'Jeux vidéo', 'slug' => 'jeux', 'widgets' => ['free_games', 'steam']],
            ['id' => 'calendrier', 'name' => 'Calendrier', 'slug' => 'calendrier', 'widgets' => ['calendar_full']],
        ];
    }

    private function normalizeViews(mixed $views): array
    {
        if (!is_array($views)) {
            return [];
        }
        $out = [];
        $slugs = [];
        foreach ($views as $view) {
            if (!is_array($view)) {
                continue;
            }
            $id = trim((string) ($view['id'] ?? ''));
            $name = trim((string) ($view['name'] ?? ''));
            $slug = trim((string) ($view['slug'] ?? ''));
            if ($id === '' || $name === '' || $slug === '' || !preg_match('/^[a-z0-9][a-z0-9-]*$/i', $slug)) {
                continue;
            }
            if (isset($slugs[strtolower($slug)])) {
                continue;
            }
            $slugs[strtolower($slug)] = true;
            $widgets = [];
            foreach (is_array($view['widgets'] ?? null) ? $view['widgets'] : [] as $widgetId) {
                if (is_string($widgetId) && WidgetMetadata::isValidId($widgetId) && !in_array($widgetId, $widgets, true)) {
                    $widgets[] = $widgetId;
                }
            }

            $columns = null;
            if (isset($view['columns']) && is_int($view['columns']) && $view['columns'] >= 1 && $view['columns'] <= 12) {
                $columns = $view['columns'];
            }
            $rows = null;
            if (isset($view['rows']) && is_int($view['rows']) && $view['rows'] >= 1 && $view['rows'] <= 12) {
                $rows = $view['rows'];
            }

            $layout = [];
            if (is_array($view['layout'] ?? null)) {
                $seen = [];
                foreach ($view['layout'] as $item) {
                    if (!is_array($item)) {
                        continue;
                    }
                    $widgetId = trim((string) ($item['widget'] ?? ''));
                    $part = isset($item['part']) ? trim((string) $item['part']) : '';
                    if ($widgetId === 'jellyfin' && $part === 'sessions') {
                        $part = 'playing';
                    }
                    if ($widgetId === 'steam' && $part === 'stats') {
                        $part = '';
                    }
                    if ($part !== '' && !self::validWidgetPart($widgetId, $part)) {
                        continue;
                    }
                    if ($part === '') {
                        $part = null;
                    }
                    $seenKey = $widgetId . ':' . ($part ?? '');
                    if (!WidgetMetadata::isValidId($widgetId) || isset($seen[$seenKey])) {
                        continue;
                    }
                    $colSpan = isset($item['colSpan']) && is_int($item['colSpan']) && $item['colSpan'] >= 1 && $item['colSpan'] <= 12 ? $item['colSpan'] : 1;
                    $rowSpan = isset($item['rowSpan']) && is_int($item['rowSpan']) && $item['rowSpan'] >= 1 && $item['rowSpan'] <= 12 ? $item['rowSpan'] : 1;
                    $entry = ['widget' => $widgetId, 'colSpan' => $colSpan, 'rowSpan' => $rowSpan];
                    if ($part !== null) {
                        $entry['part'] = $part;
                    }
                    if (isset($item['colStart']) && is_int($item['colStart']) && $item['colStart'] >= 1 && $item['colStart'] <= 12) {
                        $entry['colStart'] = $item['colStart'];
                    }
                    if (isset($item['rowStart']) && is_int($item['rowStart']) && $item['rowStart'] >= 1 && $item['rowStart'] <= 12) {
                        $entry['rowStart'] = $item['rowStart'];
                    }
                    $seen[$seenKey] = true;
                    $layout[] = $entry;
                }
            }

            if ($layout !== []) {
                if ($columns === null) {
                    $columns = 3;
                }
                if ($rows === null) {
                    $rows = 2;
                }
                $widgets = array_values(array_unique(array_column($layout, 'widget')));
            }

            if ($widgets === []) {
                continue;
            }

            $normalizedView = ['id' => $id, 'name' => $name, 'slug' => $slug, 'widgets' => $widgets];
            if ($columns !== null) {
                $normalizedView['columns'] = $columns;
            }
            if ($rows !== null) {
                $normalizedView['rows'] = $rows;
            }
            if ($layout !== []) {
                $normalizedView['layout'] = $layout;
            }
            $out[] = $normalizedView;
        }

        return $out;
    }

    private function normalizeDashboard(mixed $d): ?array
    {
        if (!is_array($d)) {
            return null;
        }
        $columns = isset($d['columns']) && is_int($d['columns']) && $d['columns'] >= 1 && $d['columns'] <= 12 ? $d['columns'] : null;
        $rows = isset($d['rows']) && is_int($d['rows']) && $d['rows'] >= 1 && $d['rows'] <= 12 ? $d['rows'] : null;
        $layout = [];
        $seen = [];
        foreach (is_array($d['layout'] ?? null) ? $d['layout'] : [] as $item) {
            if (!is_array($item)) {
                continue;
            }
            $widgetId = trim((string) ($item['widget'] ?? ''));
            if (!WidgetMetadata::isValidId($widgetId)) {
                continue;
            }
            $part = isset($item['part']) ? trim((string) $item['part']) : '';
            if ($widgetId === 'jellyfin' && $part === 'sessions') {
                $part = 'playing';
            }
            if ($widgetId === 'steam' && $part === 'stats') {
                $part = '';
            }
            if ($part !== '' && !self::validWidgetPart($widgetId, $part)) {
                continue;
            }
            if ($part === '') {
                $part = null;
            }
            $seenKey = $widgetId . ':' . ($part ?? '');
            if (isset($seen[$seenKey])) {
                continue;
            }
            $colSpan = isset($item['colSpan']) && is_int($item['colSpan']) && $item['colSpan'] >= 1 && $item['colSpan'] <= 12 ? $item['colSpan'] : 1;
            $rowSpan = isset($item['rowSpan']) && is_int($item['rowSpan']) && $item['rowSpan'] >= 1 && $item['rowSpan'] <= 12 ? $item['rowSpan'] : 1;
            $entry = ['widget' => $widgetId, 'colSpan' => $colSpan, 'rowSpan' => $rowSpan];
            if ($part !== null) {
                $entry['part'] = $part;
            }
            if (isset($item['colStart']) && is_int($item['colStart']) && $item['colStart'] >= 1 && $item['colStart'] <= 12) {
                $entry['colStart'] = $item['colStart'];
            }
            if (isset($item['rowStart']) && is_int($item['rowStart']) && $item['rowStart'] >= 1 && $item['rowStart'] <= 12) {
                $entry['rowStart'] = $item['rowStart'];
            }
            $seen[$seenKey] = true;
            $layout[] = $entry;
        }
        if ($layout === []) {
            return null;
        }
        if ($columns === null) {
            $columns = 3;
        }
        if ($rows === null) {
            $rows = 2;
        }
        return [
            'columns' => $columns,
            'rows' => $rows,
            'layout' => $layout,
            'widgets' => array_values(array_unique(array_column($layout, 'widget'))),
        ];
    }

    private function normalizeCity(mixed $w): ?array
    {
        if (!is_array($w)
            || !is_string($w['name'] ?? null) || trim($w['name']) === ''
            || !is_numeric($w['latitude'] ?? null)
            || !is_numeric($w['longitude'] ?? null)
            || !is_string($w['timezone'] ?? null) || trim($w['timezone']) === ''
        ) {
            return null;
        }

        return [
            'name' => trim($w['name']),
            'admin1' => is_string($w['admin1'] ?? null) ? $w['admin1'] : '',
            'country' => is_string($w['country'] ?? null) ? $w['country'] : '',
            'latitude' => (float) $w['latitude'],
            'longitude' => (float) $w['longitude'],
            'timezone' => trim($w['timezone']),
        ];
    }

    private function normalizeRepoFilter(mixed $f): array
    {
        if (!is_array($f)) {
            return ['mode' => 'all', 'repos' => []];
        }
        $mode = in_array($f['mode'] ?? null, ['all', 'selected'], true) ? $f['mode'] : 'all';
        $repos = is_array($f['repos'] ?? null) ? array_values(array_filter($f['repos'], 'is_string')) : [];

        return ['mode' => $mode, 'repos' => $repos];
    }
    private function normalizeGoogleAccounts(mixed $accounts): array
    {
        if (!is_array($accounts)) {
            return [];
        }
        $norm = [];
        $seen = [];
        foreach ($accounts as $acc) {
            if (!is_array($acc)) {
                continue;
            }
            $email = trim((string) ($acc['email'] ?? ''));
            if ($email === '' || isset($seen[$email])) {
                continue;
            }
            $seen[$email] = true;
            $norm[] = [
                'email' => $email,
                'accessToken' => is_string($acc['accessToken'] ?? null) ? $acc['accessToken'] : '',
                'refreshToken' => is_string($acc['refreshToken'] ?? null) ? $acc['refreshToken'] : '',
                'expiresAt' => (int) ($acc['expiresAt'] ?? 0),
                'connected' => (bool) ($acc['connected'] ?? true),
            ];
        }
        return array_values($norm);
    }

    public function getGoogleAccounts(): array
    {
        return $this->getConfig()['googleAccounts'] ?? [];
    }

    public function addGoogleAccount(array $account): void
    {
        $accounts = $this->getGoogleAccounts();
        $email = (string) ($account['email'] ?? '');
        $found = false;
        foreach ($accounts as $i => $a) {
            if (($a['email'] ?? '') === $email) {
                $accounts[$i] = array_merge($a, $account);
                $found = true;
                break;
            }
        }
        if (!$found) {
            $accounts[] = $account;
        }
        $this->update(['googleAccounts' => $accounts]);
    }

    public function removeGoogleAccount(string $email): void
    {
        $accounts = array_values(array_filter(
            $this->getGoogleAccounts(),
            static fn (array $a): bool => ($a['email'] ?? '') !== $email
        ));
        $this->update(['googleAccounts' => $accounts]);
    }

    public function getGoogleAccountByEmail(string $email): ?array
    {
        foreach ($this->getGoogleAccounts() as $acc) {
            if (($acc['email'] ?? '') === $email) {
                return $acc;
            }
        }
        return null;
    }

    private static function validWidgetPart(string $widgetId, string $part): bool
    {
        $parts = [
            'jellyfin' => ['counts', 'playing', 'movies', 'episodes', 'series', 'recent', 'stats', 'collections', 'server'],
            'free_games' => ['free', 'promos'],
            'steam' => ['account'],
        ];
        return isset($parts[$widgetId]) && in_array($part, $parts[$widgetId], true);
    }
}
