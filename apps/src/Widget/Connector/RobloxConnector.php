<?php
declare(strict_types=1);

namespace App\Widget\Connector;

use App\Settings\SettingsService;
use Symfony\Contracts\HttpClient\HttpClientInterface;

final class RobloxConnector implements \App\Widget\WidgetConnectorInterface
{
    private const UA = 'Rita/1.0 (https://github.com/koromerzhin/rita)';

    public function __construct(
        private readonly HttpClientInterface $httpClient,
        private readonly SettingsService $settings,
    ) {
    }

    public static function widgetId(): string
    {
        return 'roblox';
    }

    public function fetch(): array
    {
        $cfg = $this->settings->getConfig();
        $username = trim((string) ($cfg['robloxUsername'] ?? ''));
        $cookie = $this->settings->getSecret('roblox_cookie');

        if ($username === '') {
            return ['configured' => false];
        }

        $partial = false;
        $csrfToken = null;

        // Resolve username or numeric userId -> userId
        $userId = null;
        if (ctype_digit($username)) {
            $userId = (int) $username;
        } else {
            try {
                $resp = $this->httpClient->request('POST', 'https://users.roblox.com/v1/usernames/users', [
                'json' => ['usernames' => [$username], 'excludeBannedUsers' => false],
                'headers' => ['User-Agent' => self::UA, 'Content-Type' => 'application/json'],
            ]);
            if ($resp->getStatusCode() < 400) {
                $json = $resp->toArray(false);
                $userId = isset($json['data'][0]['id']) ? (int) $json['data'][0]['id'] : null;
            }
        } catch (\Throwable) {
            $userId = null;
        }
        }
        if ($userId === null || $userId <= 0) {
            throw new \RuntimeException('Utilisateur Roblox introuvable ou API indisponible.');
        }

        // Public profile
        $profile = null;
        try {
            $resp = $this->httpClient->request('GET', 'https://users.roblox.com/v1/users/' . $userId, [
                'headers' => ['User-Agent' => self::UA],
            ]);
            if ($resp->getStatusCode() < 400) {
                $j = $resp->toArray(false);
                $profile = [
                    'id' => $userId,
                    'name' => (string) ($j['name'] ?? $username),
                    'displayName' => (string) ($j['displayName'] ?? $j['name'] ?? $username),
                    'description' => (string) ($j['description'] ?? ''),
                    'created' => isset($j['created']) ? (string) $j['created'] : null,
                    'isBanned' => (bool) ($j['isBanned'] ?? false),
                    'hasVerifiedBadge' => (bool) ($j['hasVerifiedBadge'] ?? false),
                ];
            } else {
                $partial = true;
            }
        } catch (\Throwable) {
            $partial = true;
        }
        if ($profile === null) {
            $profile = ['id' => $userId, 'name' => $username, 'displayName' => $username, 'description' => '', 'created' => null, 'isBanned' => false, 'hasVerifiedBadge' => false];
        }

        // Counts
        $friendsCount = 0;
        $followersCount = 0;
        $followingCount = 0;
        foreach ([
            'friends' => ['url' => 'https://friends.roblox.com/v1/users/' . $userId . '/friends/count', 'target' => 'friendsCount'],
            'followers' => ['url' => 'https://friends.roblox.com/v1/users/' . $userId . '/followers/count', 'target' => 'followersCount'],
            'following' => ['url' => 'https://friends.roblox.com/v1/users/' . $userId . '/followings/count', 'target' => 'followingCount'],
        ] as $key => $info) {
            try {
                $resp = $this->httpClient->request('GET', $info['url'], ['headers' => ['User-Agent' => self::UA]]);
                if ($resp->getStatusCode() < 400) {
                    $j = $resp->toArray(false);
                    if ($key === 'friends') {
                        $friendsCount = (int) ($j['count'] ?? 0);
                    } elseif ($key === 'followers') {
                        $followersCount = (int) ($j['count'] ?? 0);
                    } else {
                        $followingCount = (int) ($j['count'] ?? 0);
                    }
                }
            } catch (\Throwable) {
                // ignore count errors
            }
        }

        // Avatar
        $avatarUrl = null;
        try {
            $resp = $this->httpClient->request('GET', 'https://thumbnails.roblox.com/v1/users/avatar-headshot', [
                'query' => ['userIds' => $userId, 'size' => '150x150', 'format' => 'Png', 'isCircular' => 'false'],
                'headers' => ['User-Agent' => self::UA],
            ]);
            if ($resp->getStatusCode() < 400) {
                $j = $resp->toArray(false);
                $avatarUrl = $j['data'][0]['imageUrl'] ?? null;
            }
        } catch (\Throwable) {
            // optional
        }

        $data = [
            'configured' => true,
            'cookieConfigured' => $cookie !== null && $cookie !== '',
            'user' => $profile,
            'stats' => [
                'friends' => $friendsCount,
                'followers' => $followersCount,
                'following' => $followingCount,
            ],
            'avatarUrl' => $avatarUrl,
            'friends' => [],
            'onlineCount' => 0,
        ];

        // Friends + presence only if cookie provided
        if ($cookie !== null && $cookie !== '') {
            $friendIds = [];
            $friendMeta = [];
            $cursor = null;
            $safety = 0;
            try {
                do {
                    $query = ['limit' => 100];
                    if ($cursor !== null) {
                        $query['cursor'] = $cursor;
                    }
                    $resp = $this->httpClient->request('GET', 'https://friends.roblox.com/v1/users/' . $userId . '/friends', [
                        'query' => $query,
                        'headers' => ['User-Agent' => self::UA, 'Cookie' => '.ROBLOSECURITY=' . $cookie],
                    ]);
                    if ($resp->getStatusCode() >= 400) {
                        throw new \RuntimeException('friends http ' . $resp->getStatusCode());
                    }
                    $j = $resp->toArray(false);
                    foreach (($j['data'] ?? []) as $f) {
                        if (!is_array($f) || !isset($f['id'])) {
                            continue;
                        }
                        $fid = (int) $f['id'];
                        $friendIds[] = $fid;
                        $friendMeta[$fid] = [
                            'id' => $fid,
                            'name' => (string) ($f['name'] ?? ''),
                            'displayName' => (string) ($f['displayName'] ?? $f['name'] ?? ''),
                        ];
                    }
                    $cursor = $j['nextPageCursor'] ?? null;
                    $safety++;
                } while (is_string($cursor) && $cursor !== '' && $safety < 5);
            } catch (\Throwable) {
                $partial = true;
                $friendIds = [];
                $friendMeta = [];
            }

            // Resolve friend names/displayNames via public users endpoint (friends endpoint may omit them)
            foreach (array_chunk($friendIds, 100) as $batch) {
                if ($batch === []) {
                    continue;
                }
                try {
                    $resp = $this->httpClient->request('POST', 'https://users.roblox.com/v1/users', [
                        'json' => ['userIds' => array_values($batch)],
                        'headers' => ['User-Agent' => self::UA, 'Content-Type' => 'application/json'],
                    ]);
                    if ($resp->getStatusCode() < 400) {
                        $j = $resp->toArray(false);
                        foreach (($j['data'] ?? []) as $u) {
                            if (!is_array($u) || !isset($u['id'])) {
                                continue;
                            }
                            $fid = (int) $u['id'];
                            if (!isset($friendMeta[$fid])) {
                                $friendMeta[$fid] = ['id' => $fid, 'name' => '', 'displayName' => ''];
                            }
                            $friendMeta[$fid]['name'] = (string) ($u['name'] ?? $friendMeta[$fid]['name']);
                            $friendMeta[$fid]['displayName'] = (string) ($u['displayName'] ?? $u['name'] ?? $friendMeta[$fid]['displayName']);
                        }
                    }
                } catch (\Throwable) {
                    // names optional
                }
            }

            // avatars for friends (batches of 100)
            $avatarMap = [];
            foreach (array_chunk($friendIds, 100) as $batch) {
                if ($batch === []) {
                    continue;
                }
                try {
                    $resp = $this->httpClient->request('GET', 'https://thumbnails.roblox.com/v1/users/avatar-headshot', [
                        'query' => ['userIds' => implode(',', $batch), 'size' => '100x100', 'format' => 'Png', 'isCircular' => 'false'],
                        'headers' => ['User-Agent' => self::UA],
                    ]);
                    if ($resp->getStatusCode() < 400) {
                        $j = $resp->toArray(false);
                        foreach (($j['data'] ?? []) as $d) {
                            if (is_array($d) && isset($d['targetId'])) {
                                $avatarMap[(int) $d['targetId']] = $d['imageUrl'] ?? null;
                            }
                        }
                    }
                } catch (\Throwable) {
                    // avatars optional
                }
            }

            // presence (with CSRF handling)
            $presenceMap = [];
            if ($friendIds !== []) {
                foreach (array_chunk($friendIds, 100) as $batch) {
                    $presenceMap = array_replace($presenceMap, $this->fetchPresence($batch, $cookie, $csrfToken));
                    // keep csrf token across batches
                }
            }

            $friends = [];
            $onlineCount = 0;
            foreach ($friendIds as $fid) {
                $p = $presenceMap[$fid] ?? ['type' => 0, 'location' => null, 'placeId' => null];
                $type = (int) ($p['type'] ?? 0);
                if ($type !== 0) {
                    $onlineCount++;
                }
                $friends[] = [
                    'id' => $fid,
                    'name' => $friendMeta[$fid]['name'] ?? '',
                    'displayName' => $friendMeta[$fid]['displayName'] ?? '',
                    'avatarUrl' => $avatarMap[$fid] ?? null,
                    'presence' => [
                        'type' => $type,
                        'label' => $this->presenceLabel($type),
                        'location' => $p['location'] ?? null,
                        'placeId' => $p['placeId'] ?? null,
                    ],
                ];
            }

            // sort: online/in-game first, then offline; then name
            usort($friends, static function (array $a, array $b): int {
                $ta = (int) ($a['presence']['type'] ?? 0);
                $tb = (int) ($b['presence']['type'] ?? 0);
                $oa = $ta === 0 ? 1 : 0;
                $ob = $tb === 0 ? 1 : 0;
                if ($oa !== $ob) {
                    return $oa <=> $ob;
                }
                return strcasecmp($a['name'], $b['name']);
            });

            $data['friends'] = $friends;
            $data['onlineCount'] = $onlineCount;
        }

        if ($partial) {
            $data['_partialError'] = 'Certaines données Roblox sont indisponibles.';
        }

        return $data;
    }

    private function fetchPresence(array $userIds, string $cookie, ?string &$csrfToken): array
    {
        $ua = self::UA;
        $body = ['userIds' => array_values($userIds)];

        $doRequest = function (?string $token) use ($body, $cookie, $ua): \Symfony\Contracts\HttpClient\ResponseInterface {
            $headers = ['User-Agent' => $ua, 'Content-Type' => 'application/json', 'Cookie' => '.ROBLOSECURITY=' . $cookie];
            if ($token !== null && $token !== '') {
                $headers['X-CSRF-TOKEN'] = $token;
            }
            return $this->httpClient->request('POST', 'https://presence.roblox.com/v1/presence/users', [
                'json' => $body,
                'headers' => $headers,
            ]);
        };

        try {
            $resp = $doRequest($csrfToken);
            if ($resp->getStatusCode() === 403) {
                // Roblox returns the required CSRF token in the 403 response headers
                $token = null;
                try {
                    $headers = $resp->getHeaders(false);
                    foreach ($headers as $name => $vals) {
                        if (strtolower((string) $name) === 'x-csrf-token' && isset($vals[0]) && $vals[0] !== '') {
                            $token = (string) $vals[0];
                            break;
                        }
                    }
                } catch (\Throwable) {
                    $token = null;
                }
                if ($token === null || $token === '') {
                    $token = $this->obtainCsrfToken($cookie);
                }
                if ($token !== null && $token !== '') {
                    $csrfToken = $token;
                    $resp = $doRequest($token);
                }
            }
            if ($resp->getStatusCode() >= 400) {
                return [];
            }
            $j = $resp->toArray(false);
            $map = [];
            foreach (($j['userPresences'] ?? []) as $p) {
                if (!is_array($p) || !isset($p['userId'])) {
                    continue;
                }
                $map[(int) $p['userId']] = [
                    'type' => (int) ($p['userPresenceType'] ?? 0),
                    'location' => isset($p['lastLocation']) && $p['lastLocation'] !== '' ? (string) $p['lastLocation'] : null,
                    'placeId' => isset($p['placeId']) ? (int) $p['placeId'] : null,
                ];
            }
            return $map;
        } catch (\Throwable $e) {
            return [];
        }
    }

    private function obtainCsrfToken(string $cookie): ?string
    {
        try {
            $resp = $this->httpClient->request('POST', 'https://auth.roblox.com/v2/logout', [
                'headers' => ['User-Agent' => self::UA, 'Cookie' => '.ROBLOSECURITY=' . $cookie],
            ]);
            $headers = $resp->getHeaders(false);
            foreach (['x-csrf-token', 'X-CSRF-TOKEN'] as $h) {
                if (isset($headers[strtolower($h)][0])) {
                    return (string) $headers[strtolower($h)][0];
                }
            }
            // some clients expose headers with original casing
            foreach ($headers as $name => $vals) {
                if (strtolower($name) === 'x-csrf-token' && isset($vals[0])) {
                    return (string) $vals[0];
                }
            }
        } catch (\Throwable) {
            return null;
        }
        return null;
    }

    private function presenceLabel(int $type): string
    {
        return match ($type) {
            1 => 'En ligne',
            2 => 'En jeu',
            3 => 'En Studio',
            default => 'Hors ligne',
        };
    }
}
