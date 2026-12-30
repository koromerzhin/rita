<?php
declare(strict_types=1);

namespace App\Widget\Connector;

use App\Settings\SettingsService;
use Symfony\Contracts\HttpClient\HttpClientInterface;

final class JellyfinLastWatchedConnector implements \App\Widget\WidgetConnectorInterface
{
    public function __construct(
        private readonly HttpClientInterface $httpClient,
        private readonly SettingsService $settings,
    ) {
    }

    public static function widgetId(): string
    {
        return 'jellyfin_last';
    }

    public function fetch(): array
    {
        $cfg = $this->settings->getConfig();
        $url = trim((string) ($cfg['jellyfinUrl'] ?? ''));
        if ($url === '' || !preg_match('#^https?://#i', $url)) {
            $url = 'http://' . $url;
        }
        $url = rtrim($url, '/');
        $apiKey = $this->settings->getSecret('jellyfin_api_key');
        if ($url === '' || $apiKey === null || $apiKey === '') {
            return ['configured' => false];
        }

        $headers = [
            'X-Emby-Token' => $apiKey,
            'Authorization' => 'MediaBrowser Token="' . $apiKey . '"',
            'User-Agent' => 'Rita/1.0 (https://github.com/koromerzhin/rita)',
        ];

        // users
        $usersRaw = [];
        try {
            $resp = $this->httpClient->request('GET', $url . '/Users', ['headers' => $headers]);
            if ($resp->getStatusCode() < 400) {
                $json = $resp->toArray(false);
                if (is_array($json)) {
                    $usersRaw = $json;
                }
            } else {
                throw new \RuntimeException('jellyfin users http ' . $resp->getStatusCode());
            }
        } catch (\Throwable) {
            throw new \RuntimeException('Jellyfin injoignable ou clé API invalide.');
        }

        $result = [];
        foreach ($usersRaw as $u) {
            if (!is_array($u)) {
                continue;
            }
            $userId = (string) ($u['Id'] ?? '');
            $userName = (string) ($u['Name'] ?? '');
            if ($userId === '' || $userName === '') {
                continue;
            }
            // skip disabled users
            if (($u['Policy']['IsDisabled'] ?? false) === true) {
                continue;
            }
            try {
                $resp = $this->httpClient->request('GET', $url . '/Users/' . rawurlencode($userId) . '/Items', [
                    'query' => [
                        'SortBy' => 'DatePlayed',
                        'SortOrder' => 'Descending',
                        'Limit' => 1,
                        'Recursive' => 'true',
                        'IncludeItemTypes' => 'Movie,Episode',
                        'Fields' => 'UserData,SeriesName,ImageTags,DateCreated',
                    ],
                    'headers' => $headers,
                ]);
                if ($resp->getStatusCode() >= 400) {
                    continue;
                }
                $json = $resp->toArray(false);
                $items = $json['Items'] ?? ($json['items'] ?? []);
                if (!is_array($items) || $items === []) {
                    continue;
                }
                $it = $items[0];
                if (!is_array($it)) {
                    continue;
                }
                $userData = is_array($it['UserData'] ?? null) ? $it['UserData'] : [];
                $playedAt = null;
                if (!empty($userData['LastPlayedDate'])) {
                    try {
                        $playedAt = (new \DateTimeImmutable((string) $userData['LastPlayedDate']))->format(\DateTimeInterface::ATOM);
                    } catch (\Throwable) {
                        $playedAt = null;
                    }
                }
                $type = (string) ($it['Type'] ?? '');
                $seriesName = (string) ($it['SeriesName'] ?? '');
                $seasonNumber = isset($it['ParentIndexNumber']) ? (int) $it['ParentIndexNumber'] : null;
                $episodeNumber = isset($it['IndexNumber']) ? (int) $it['IndexNumber'] : null;
                $name = (string) ($it['Name'] ?? '');
                $itemName = $seriesName !== '' ? $seriesName . ' — ' . $name : $name;
                $imageItemId = (string) ($it['Id'] ?? '');
                if ($type === 'Episode' && !empty($it['SeriesId']) && empty($it['ImageTags']['Primary'] ?? null)) {
                    $imageItemId = (string) $it['SeriesId'];
                }
                $result[] = [
                    'userName' => $userName,
                    'itemName' => $itemName,
                    'type' => $type,
                    'seriesName' => $seriesName,
                    'seasonNumber' => $seasonNumber,
                    'episodeNumber' => $episodeNumber,
                    'playedAt' => $playedAt,
                    'itemId' => $imageItemId,
                    'hasPrimaryImage' => !empty($it['ImageTags']['Primary'] ?? null) || !empty($it['SeriesId']),
                ];
            } catch (\Throwable) {
                // skip user on error
            }
        }

        usort($result, static function (array $a, array $b): int {
            $ta = $a['playedAt'] ?? '';
            $tb = $b['playedAt'] ?? '';
            return strcmp($tb, $ta);
        });

        return [
            'configured' => true,
            'serverUrl' => $url,
            'users' => $result,
        ];
    }
}
