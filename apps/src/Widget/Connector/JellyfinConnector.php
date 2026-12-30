<?php
declare(strict_types=1);

namespace App\Widget\Connector;

use App\Settings\SettingsService;
use Symfony\Contracts\HttpClient\HttpClientInterface;
use Symfony\Contracts\HttpClient\ResponseInterface;

final class JellyfinConnector implements \App\Widget\WidgetConnectorInterface
{
    public function __construct(
        private readonly HttpClientInterface $httpClient,
        private readonly SettingsService $settings,
    ) {
    }

    public static function widgetId(): string
    {
        return 'jellyfin';
    }

    public function fetch(): array
    {
        $cfg = $this->settings->getConfig();
        $url = rtrim(trim((string) ($cfg['jellyfinUrl'] ?? '')), '/');
        $key = $this->settings->getSecret('jellyfin_api_key');

        if ($url === '' || $key === null || $key === '') {
            return ['configured' => false];
        }

        $headers = ['X-Emby-Token' => $key, 'Authorization' => 'MediaBrowser Token="' . $key . '"'];

        // Resolve a user id for per-user data (played counts, recently played).
        $userId = '';
        try {
            $usersResp = $this->httpClient->request('GET', $url . '/Users', ['headers' => $headers]);
            if ($usersResp->getStatusCode() < 400) {
                $users = $usersResp->toArray(false);
                if (is_array($users) && isset($users[0]['Id'])) {
                    $userId = (string) $users[0]['Id'];
                } elseif (is_array($users) && isset($users['Items'][0]['Id'])) {
                    $userId = (string) $users['Items'][0]['Id'];
                }
            }
        } catch (\Throwable) {
            $userId = '';
        }

        $infoResp = null;
        $countsResp = null;
        $sessionsResp = null;
        $itemsResp = null;
        $playedMoviesResp = null;
        $playedSeriesResp = null;
        $playedEpisodesResp = null;
        $recentlyPlayedResp = null;
        $collectionsResp = null;

        try {
            $infoResp = $this->httpClient->request('GET', $url . '/System/Info', ['headers' => $headers]);
            $countsResp = $this->httpClient->request('GET', $url . '/Items/Counts', ['headers' => $headers]);
            $sessionsResp = $this->httpClient->request('GET', $url . '/Sessions', ['headers' => $headers]);
            $itemsResp = $this->httpClient->request('GET', $url . '/Items', [
                'headers' => $headers,
                'query' => [
                    'SortBy' => 'DateCreated',
                    'SortOrder' => 'Descending',
                    'Limit' => 24,
                    'Recursive' => 'true',
                    'IncludeItemTypes' => 'Movie,Series,Episode,Audio',
                    'Fields' => 'DateCreated',
                ],
            ]);
            $playedMoviesResp = $this->httpClient->request('GET', $url . '/Items', [
                'headers' => $headers,
                'query' => array_filter([
                    'IncludeItemTypes' => 'Movie',
                    'IsPlayed' => 'true',
                    'Recursive' => 'true',
                    'Limit' => 0,
                    'UserId' => $userId !== '' ? $userId : null,
                ], static fn ($v): bool => $v !== null),
            ]);
            $playedSeriesResp = $this->httpClient->request('GET', $url . '/Items', [
                'headers' => $headers,
                'query' => array_filter([
                    'IncludeItemTypes' => 'Series',
                    'IsPlayed' => 'true',
                    'Recursive' => 'true',
                    'Limit' => 0,
                    'UserId' => $userId !== '' ? $userId : null,
                ], static fn ($v): bool => $v !== null),
            ]);
            $playedEpisodesResp = $this->httpClient->request('GET', $url . '/Items', [
                'headers' => $headers,
                'query' => array_filter([
                    'IncludeItemTypes' => 'Episode',
                    'IsPlayed' => 'true',
                    'Recursive' => 'true',
                    'Limit' => 0,
                    'UserId' => $userId !== '' ? $userId : null,
                ], static fn ($v): bool => $v !== null),
            ]);
            $recentlyPlayedResp = $this->httpClient->request('GET', $url . '/Items', [
                'headers' => $headers,
                'query' => array_filter([
                    'SortBy' => 'DatePlayed',
                    'SortOrder' => 'Descending',
                    'Limit' => 8,
                    'Recursive' => 'true',
                    'IncludeItemTypes' => 'Movie,Series,Episode',
                    'Fields' => 'UserData,DateCreated',
                    'UserId' => $userId !== '' ? $userId : null,
                ], static fn ($v): bool => $v !== null),
            ]);
            $collectionsResp = $this->httpClient->request('GET', $url . '/Items', [
                'headers' => $headers,
                'query' => [
                    'SortBy' => 'DateCreated',
                    'SortOrder' => 'Descending',
                    'Limit' => 24,
                    'Recursive' => 'true',
                    'IncludeItemTypes' => 'BoxSet,Playlist',
                    'Fields' => 'ChildCount',
                ],
            ]);
        } catch (\Throwable $e) {
            throw new \RuntimeException('Serveur Jellyfin injoignable depuis Docker — vérifier l\'URL et l\'accessibilité réseau depuis la stack.');
        }

        // System/Info
        $info = [];
        try {
            if ($infoResp instanceof ResponseInterface && $infoResp->getStatusCode() < 400) {
                $info = $infoResp->toArray(false);
            } elseif ($infoResp instanceof ResponseInterface) {
                $status = $infoResp->getStatusCode();
                if (in_array($status, [401, 403], true)) {
                    throw new \RuntimeException('Accès Jellyfin refusé (HTTP ' . $status . ') — vérifier la clé API.');
                }
                throw new \RuntimeException('Serveur Jellyfin injoignable depuis Docker — vérifier l\'URL et l\'accessibilité réseau depuis la stack.');
            }
        } catch (\RuntimeException $e) {
            throw $e;
        } catch (\Throwable) {
            throw new \RuntimeException('Serveur Jellyfin injoignable depuis Docker — vérifier l\'URL et l\'accessibilité réseau depuis la stack.');
        }

        if ($info === [] && $infoResp instanceof ResponseInterface && $infoResp->getStatusCode() >= 400) {
            $status = $infoResp->getStatusCode();
            if (in_array($status, [401, 403], true)) {
                throw new \RuntimeException('Accès Jellyfin refusé (HTTP ' . $status . ') — vérifier la clé API.');
            }
            throw new \RuntimeException('Serveur Jellyfin injoignable depuis Docker — vérifier l\'URL et l\'accessibilité réseau depuis la stack.');
        }

        // Counts
        $counts = [];
        try {
            if ($countsResp instanceof ResponseInterface && $countsResp->getStatusCode() < 400) {
                $counts = $countsResp->toArray(false);
            } else {
                throw new \RuntimeException('counts');
            }
        } catch (\Throwable) {
            throw new \RuntimeException('Serveur Jellyfin injoignable depuis Docker — vérifier l\'URL et l\'accessibilité réseau depuis la stack.');
        }

        // Sessions (tolerant)
        $sessionsRaw = [];
        $partial = false;
        if ($sessionsResp instanceof ResponseInterface) {
            try {
                if ($sessionsResp->getStatusCode() < 400) {
                    $sessionsRaw = $sessionsResp->toArray(false);
                    if (!is_array($sessionsRaw)) {
                        $sessionsRaw = [];
                    }
                } else {
                    $partial = true;
                }
            } catch (\Throwable) {
                $partial = true;
            }
        } else {
            $partial = true;
        }

        // Items with fallback userId on 400
        $itemsRaw = [];
        $itemsOk = false;
        if ($itemsResp instanceof ResponseInterface) {
            try {
                if ($itemsResp->getStatusCode() < 400) {
                    $itemsRaw = $itemsResp->toArray(false);
                    if (is_array($itemsRaw) && isset($itemsRaw['Items']) && is_array($itemsRaw['Items'])) {
                        $itemsRaw = $itemsRaw['Items'];
                    } elseif (is_array($itemsRaw) && array_is_list($itemsRaw)) {
                        // already list
                    } else {
                        $itemsRaw = [];
                    }
                    $itemsOk = true;
                } elseif ($itemsResp->getStatusCode() === 400) {
                    // fallback users
                    try {
                        $usersResp = $this->httpClient->request('GET', $url . '/Users', ['headers' => $headers]);
                        if ($usersResp->getStatusCode() < 400) {
                            $users = $usersResp->toArray(false);
                            $userId = '';
                            if (is_array($users) && isset($users[0]['Id'])) {
                                $userId = (string) $users[0]['Id'];
                            } elseif (is_array($users) && isset($users['Items'][0]['Id'])) {
                                $userId = (string) $users['Items'][0]['Id'];
                            }
                            if ($userId !== '') {
                                $itemsResp2 = $this->httpClient->request('GET', $url . '/Users/' . rawurlencode($userId) . '/Items', [
                                    'headers' => $headers,
                                    'query' => [
                                        'SortBy' => 'DateCreated',
                                        'SortOrder' => 'Descending',
                                        'Limit' => 24,
                                        'Recursive' => 'true',
                                        'IncludeItemTypes' => 'Movie,Series,Episode,Audio',
                                        'Fields' => 'DateCreated',
                                    ],
                                ]);
                                if ($itemsResp2->getStatusCode() < 400) {
                                    $data2 = $itemsResp2->toArray(false);
                                    if (is_array($data2) && isset($data2['Items']) && is_array($data2['Items'])) {
                                        $itemsRaw = $data2['Items'];
                                    } elseif (is_array($data2) && array_is_list($data2)) {
                                        $itemsRaw = $data2;
                                    }
                                    $itemsOk = true;
                                } else {
                                    $partial = true;
                                }
                            } else {
                                $partial = true;
                            }
                        } else {
                            $partial = true;
                        }
                    } catch (\Throwable) {
                        $partial = true;
                    }
                } else {
                    $partial = true;
                }
            } catch (\Throwable) {
                $partial = true;
            }
        }

        if (!$itemsOk) {
            $itemsRaw = [];
        }

        // sessions mapping
        $sessions = [];
        if (is_array($sessionsRaw)) {
            foreach ($sessionsRaw as $s) {
                if (!is_array($s)) {
                    continue;
                }
                $np = (isset($s['NowPlayingItem']) && is_array($s['NowPlayingItem'])) ? $s['NowPlayingItem'] : null;
                if (!is_array($np)) {
                    continue;
                }
                $playState = is_array($s['PlayState'] ?? null) ? $s['PlayState'] : [];
                $isPlaying = array_key_exists('IsPlaying', $playState)
                    ? (bool) $playState['IsPlaying']
                    : !(bool) ($playState['IsPaused'] ?? false);
                $seriesName = isset($np['SeriesName']) && is_string($np['SeriesName']) ? $np['SeriesName'] : '';
                $name = (string) ($np['Name'] ?? '');
                $itemName = $seriesName !== '' ? $seriesName . ' — ' . $name : $name;
                $positionTicks = (int) ($s['PlayState']['PositionTicks'] ?? 0);
                if ($positionTicks === 0 && isset($np['PositionTicks'])) {
                    $positionTicks = (int) $np['PositionTicks'];
                }
                $runtimeTicks = (int) ($np['RunTimeTicks'] ?? 0);
                $imageItemId = (string) ($np['Id'] ?? '');
                if (($np['Type'] ?? '') === 'Episode' && !empty($np['SeriesId']) && empty($np['ImageTags']['Primary'] ?? null)) {
                    $imageItemId = (string) $np['SeriesId'];
                }
                $sessions[] = [
                    'sessionId' => (string) ($s['Id'] ?? ''),
                    'userName' => (string) ($s['UserName'] ?? ''),
                    'itemName' => $itemName,
                    'client' => (string) ($s['Client'] ?? ''),
                    'deviceName' => (string) ($s['DeviceName'] ?? ''),
                    'playState' => $isPlaying ? 'playing' : 'paused',
                    'positionTicks' => $positionTicks,
                    'runtimeTicks' => $runtimeTicks,
                    'progressPercent' => $runtimeTicks > 0 ? round($positionTicks / $runtimeTicks * 100, 1) : 0,
                    'itemId' => $imageItemId,
                    'imageTag' => $np['ImageTags']['Primary'] ?? null,
                    'lastActivityDate' => (string) ($s['LastActivityDate'] ?? ''),
                ];
            }
        }

        // recent mapping
        $recent = [];
        foreach (array_slice(is_array($itemsRaw) ? $itemsRaw : [], 0, 24) as $it) {
            if (!is_array($it)) {
                continue;
            }
            $dateCreated = null;
            if (!empty($it['DateCreated'])) {
                try {
                    $dateCreated = (new \DateTimeImmutable((string) $it['DateCreated']))->format(DATE_ATOM);
                } catch (\Throwable) {
                    $dateCreated = null;
                }
            }
            $recent[] = [
                'id' => (string) ($it['Id'] ?? ''),
                'name' => (string) ($it['Name'] ?? ''),
                'type' => (string) ($it['Type'] ?? ''),
                'dateCreatedIso' => $dateCreated,
                'hasPrimaryImage' => !empty($it['ImageTags']['Primary'] ?? null),
                'seriesName' => (string) ($it['SeriesName'] ?? ''),
                'seasonNumber' => isset($it['ParentIndexNumber']) ? (int) $it['ParentIndexNumber'] : null,
                'episodeNumber' => isset($it['IndexNumber']) ? (int) $it['IndexNumber'] : null,
            ];
        }

        $allRecent = $recent;
        $recent = array_slice($allRecent, 0, 8);
        $recentMovies = array_values(array_filter($allRecent, static fn (array $x): bool => ($x['type'] ?? '') === 'Movie'));
        $recentSeries = array_values(array_filter($allRecent, static fn (array $x): bool => ($x['type'] ?? '') === 'Series'));
        $recentEpisodes = array_values(array_filter($allRecent, static fn (array $x): bool => ($x['type'] ?? '') === 'Episode'));
        $recentMovies = array_slice($recentMovies, 0, 8);
        $recentSeries = array_slice($recentSeries, 0, 8);
        $recentEpisodes = array_slice($recentEpisodes, 0, 8);

        // Stats: played counts
        $playedMovies = 0;
        $playedSeries = 0;
        $playedEpisodes = 0;
        foreach ([
            'movies' => [$playedMoviesResp, &$playedMovies],
            'series' => [$playedSeriesResp, &$playedSeries],
            'episodes' => [$playedEpisodesResp, &$playedEpisodes],
        ] as $kind => [$resp, &$target]) {
            if ($resp instanceof ResponseInterface) {
                try {
                    if ($resp->getStatusCode() < 400) {
                        $arr = $resp->toArray(false);
                        if (is_array($arr) && isset($arr['TotalRecordCount'])) {
                            $target = (int) $arr['TotalRecordCount'];
                        }
                    } else {
                        $partial = true;
                    }
                } catch (\Throwable) {
                    $partial = true;
                }
            } else {
                $partial = true;
            }
        }
        unset($target);

        // Recently played
        $recentlyPlayed = [];
        if ($recentlyPlayedResp instanceof ResponseInterface) {
            try {
                if ($recentlyPlayedResp->getStatusCode() < 400) {
                    $rp = $recentlyPlayedResp->toArray(false);
                    $rpItems = (is_array($rp) && isset($rp['Items']) && is_array($rp['Items'])) ? $rp['Items'] : [];
                    foreach (array_slice($rpItems, 0, 8) as $it) {
                        if (!is_array($it)) {
                            continue;
                        }
                        $ud = is_array($it['UserData'] ?? null) ? $it['UserData'] : [];
                        $datePlayed = null;
                        if (!empty($ud['LastPlayedDate'])) {
                            try {
                                $datePlayed = (new \DateTimeImmutable((string) $ud['LastPlayedDate']))->format(DATE_ATOM);
                            } catch (\Throwable) {
                                $datePlayed = null;
                            }
                        }
                        $imageItemId = (string) ($it['Id'] ?? '');
                        if (($it['Type'] ?? '') === 'Episode' && !empty($it['SeriesId']) && empty($it['ImageTags']['Primary'] ?? null)) {
                            $imageItemId = (string) $it['SeriesId'];
                        }
                        $recentlyPlayed[] = [
                            'id' => (string) ($it['Id'] ?? ''),
                            'name' => (string) ($it['Name'] ?? ''),
                            'type' => (string) ($it['Type'] ?? ''),
                            'seriesName' => (string) ($it['SeriesName'] ?? ''),
                            'datePlayedIso' => $datePlayed,
                            'hasPrimaryImage' => !empty($it['ImageTags']['Primary'] ?? null),
                            'itemId' => $imageItemId,
                            'imageTag' => $it['ImageTags']['Primary'] ?? null,
                        ];
                    }
                } else {
                    $partial = true;
                }
            } catch (\Throwable) {
                $partial = true;
            }
        } else {
            $partial = true;
        }

        // Collections & playlists
        $collections = [];
        if ($collectionsResp instanceof ResponseInterface) {
            try {
                if ($collectionsResp->getStatusCode() < 400) {
                    $cr = $collectionsResp->toArray(false);
                    $crItems = (is_array($cr) && isset($cr['Items']) && is_array($cr['Items'])) ? $cr['Items'] : [];
                    foreach ($crItems as $it) {
                        if (!is_array($it)) {
                            continue;
                        }
                        $type = (string) ($it['Type'] ?? '');
                        if (!in_array($type, ['BoxSet', 'Playlist'], true)) {
                            continue;
                        }
                        $collections[] = [
                            'id' => (string) ($it['Id'] ?? ''),
                            'name' => (string) ($it['Name'] ?? ''),
                            'type' => $type === 'BoxSet' ? 'collection' : 'playlist',
                            'childCount' => isset($it['ChildCount']) ? (int) $it['ChildCount'] : null,
                            'hasPrimaryImage' => !empty($it['ImageTags']['Primary'] ?? null),
                            'imageTag' => $it['ImageTags']['Primary'] ?? null,
                        ];
                    }
                } else {
                    $partial = true;
                }
            } catch (\Throwable) {
                $partial = true;
            }
        } else {
            $partial = true;
        }

        $data = [
            'configured' => true,
            'server' => [
                'name' => (string) ($info['ServerName'] ?? ''),
                'version' => (string) ($info['Version'] ?? ''),
                'os' => (string) ($info['OperatingSystem'] ?? ''),
                'id' => (string) ($info['Id'] ?? ''),
                'hasPendingRestart' => (bool) ($info['HasPendingRestart'] ?? false),
                'isShuttingDown' => (bool) ($info['IsShuttingDown'] ?? false),
                'startupWizardCompleted' => (bool) ($info['StartupWizardCompleted'] ?? true),
                'localAddress' => (string) ($info['LocalAddress'] ?? ''),
            ],
            'counts' => [
                'movies' => (int) ($counts['MovieCount'] ?? 0),
                'series' => (int) ($counts['SeriesCount'] ?? 0),
                'episodes' => (int) ($counts['EpisodeCount'] ?? 0),
                'songs' => (int) ($counts['SongCount'] ?? 0),
                'albums' => (int) ($counts['AlbumCount'] ?? 0),
                'collections' => (int) ($counts['BoxSetCount'] ?? 0),
            ],
            'serverUrl' => rtrim($url, '/'),
            'sessions' => $sessions,
            'recent' => $recent,
            'recentMovies' => $recentMovies,
            'recentSeries' => $recentSeries,
            'recentEpisodes' => $recentEpisodes,
            'stats' => [
                'playedMovies' => $playedMovies,
                'playedSeries' => $playedSeries,
                'playedEpisodes' => $playedEpisodes,
                'recentlyPlayed' => $recentlyPlayed,
            ],
            'collections' => $collections,
        ];

        if ($partial) {
            $data['_partialError'] = 'Certaines données Jellyfin sont indisponibles.';
        }

        return $data;
    }
}
