<?php
declare(strict_types=1);

namespace App\Widget\Connector;

use App\Settings\SettingsService;
use Symfony\Contracts\HttpClient\HttpClientInterface;
use Symfony\Contracts\HttpClient\ResponseInterface;

final class SteamConnector implements \App\Widget\WidgetConnectorInterface
{
    public function __construct(
        private readonly HttpClientInterface $httpClient,
        private readonly SettingsService $settings,
    ) {
    }

    public static function widgetId(): string
    {
        return 'steam';
    }

    public function fetch(): array
    {
        $cfg = $this->settings->getConfig();
        $steamId = trim((string) ($cfg['steamId'] ?? ''));
        $apiKey = $this->settings->getSecret('steam_api_key');

        if ($steamId === '' || $apiKey === null || $apiKey === '') {
            return ['configured' => false];
        }

        $ua = 'Rita/1.0 (https://github.com/koromerzhin/rita)';
        $partial = false;

        // Account (profile)
        $account = null;
        try {
            $profResp = $this->httpClient->request('GET', 'https://api.steampowered.com/ISteamUser/GetPlayerSummaries/v2/', [
                'query' => [
                    'key' => $apiKey,
                    'steamids' => $steamId,
                ],
                'headers' => ['User-Agent' => $ua],
            ]);
            if ($profResp->getStatusCode() < 400) {
                $pj = $profResp->toArray(false);
                $player = $pj['response']['players'][0] ?? null;
                if (is_array($player)) {
                    $level = null;
                    try {
                        $lvlResp = $this->httpClient->request('GET', 'https://api.steampowered.com/IPlayerService/GetSteamLevel/v1/', [
                            'query' => [
                                'key' => $apiKey,
                                'steamid' => $steamId,
                            ],
                            'headers' => ['User-Agent' => $ua],
                        ]);
                        if ($lvlResp->getStatusCode() < 400) {
                            $lj = $lvlResp->toArray(false);
                            $level = isset($lj['response']['player_level']) ? (int) $lj['response']['player_level'] : null;
                        }
                    } catch (\Throwable) {
                        // level optional
                    }
                    $account = [
                        'personaName' => (string) ($player['personaname'] ?? ''),
                        'profileUrl' => (string) ($player['profileurl'] ?? ''),
                        'avatarUrl' => (string) ($player['avatarfull'] ?? $player['avatarmedium'] ?? $player['avatar'] ?? ''),
                        'personaState' => (int) ($player['personastate'] ?? 0),
                        'communityVisibilityState' => (int) ($player['communityvisibilitystate'] ?? 0),
                        'timeCreated' => isset($player['timecreated']) ? (new \DateTimeImmutable('@' . (int) $player['timecreated']))->format(\DateTimeInterface::ATOM) : null,
                        'steamLevel' => $level,
                        'countryCode' => (string) ($player['loccountrycode'] ?? ''),
                    ];
                }
            } else {
                $partial = true;
            }
        } catch (\Throwable) {
            $partial = true;
        }

        // Owned games
        $games = [];
        $gameCount = 0;
        $totalPlaytime = 0;
        $totalPlaytime2Weeks = 0;
        try {
            $resp = $this->httpClient->request('GET', 'https://api.steampowered.com/IPlayerService/GetOwnedGames/v1/', [
                'query' => [
                    'key' => $apiKey,
                    'steamid' => $steamId,
                    'format' => 'json',
                    'include_appinfo' => 1,
                    'include_played_free_games' => 1,
                ],
                'headers' => ['User-Agent' => $ua],
            ]);
            if ($resp->getStatusCode() < 400) {
                $json = $resp->toArray(false);
                $owned = $json['response']['games'] ?? [];
                if (is_array($owned)) {
                    foreach ($owned as $g) {
                        if (!is_array($g)) {
                            continue;
                        }
                        $games[] = [
                            'appid' => (int) ($g['appid'] ?? 0),
                            'name' => (string) ($g['name'] ?? ''),
                            'playtimeMinutes' => (int) ($g['playtime_forever'] ?? 0),
                            'playtime2WeeksMinutes' => (int) ($g['playtime_2weeks'] ?? 0),
                            'imgIconUrl' => isset($g['img_icon_url']) && $g['img_icon_url'] !== ''
                                ? 'https://media.steampowered.com/steamcommunity/public/images/apps/' . (int) ($g['appid'] ?? 0) . '/' . $g['img_icon_url'] . '.jpg'
                                : null,
                            'achievements' => null,
                        ];
                        $totalPlaytime += (int) ($g['playtime_forever'] ?? 0);
                        $totalPlaytime2Weeks += (int) ($g['playtime_2weeks'] ?? 0);
                    }
                    $gameCount = (int) ($json['response']['game_count'] ?? count($games));
                }
            } else {
                throw new \RuntimeException('steam games http ' . $resp->getStatusCode());
            }
        } catch (\Throwable) {
            throw new \RuntimeException('Steam injoignable ou clé/SteamID invalide.');
        }

        // sort by playtime desc
        usort($games, static fn (array $a, array $b): int => $b['playtimeMinutes'] <=> $a['playtimeMinutes']);

        // achievements for top 5 played games
        $achievementsUnlocked = 0;
        $achievementsTotal = 0;
        $top = array_slice($games, 0, 5);
        foreach ($top as $i => $g) {
            $appid = (int) $g['appid'];
            if ($appid <= 0) {
                continue;
            }
            try {
                $achResp = $this->httpClient->request('GET', 'https://api.steampowered.com/ISteamUserStats/GetPlayerAchievements/v1/', [
                    'query' => [
                        'key' => $apiKey,
                        'steamid' => $steamId,
                        'appid' => $appid,
                        'format' => 'json',
                    ],
                    'headers' => ['User-Agent' => $ua],
                ]);
                $schemaResp = $this->httpClient->request('GET', 'https://api.steampowered.com/ISteamUserStats/GetSchemaForGame/v2/', [
                    'query' => [
                        'key' => $apiKey,
                        'appid' => $appid,
                        'format' => 'json',
                    ],
                    'headers' => ['User-Agent' => $ua],
                ]);
                $unlocked = 0;
                $total = 0;
                if ($achResp->getStatusCode() < 400) {
                    $aj = $achResp->toArray(false);
                    $achs = $aj['playerstats']['achievements'] ?? [];
                    if (is_array($achs)) {
                        foreach ($achs as $a) {
                            if (!is_array($a)) {
                                continue;
                            }
                            $total++;
                            if (($a['achieved'] ?? 0) == 1) {
                                $unlocked++;
                            }
                        }
                    }
                }
                if ($schemaResp->getStatusCode() < 400 && $total === 0) {
                    $sj = $schemaResp->toArray(false);
                    $schemaAchs = $sj['game']['availableGameStats']['achievements'] ?? [];
                    if (is_array($schemaAchs)) {
                        $total = count($schemaAchs);
                    }
                }
                $games[$i]['achievements'] = ['unlocked' => $unlocked, 'total' => $total];
                $achievementsUnlocked += $unlocked;
                $achievementsTotal += $total;
            } catch (\Throwable) {
                $partial = true;
                $games[$i]['achievements'] = null;
            }
        }

        $data = [
            'configured' => true,
            'steamId' => $steamId,
            'account' => $account,
            'gameCount' => $gameCount,
            'totalPlaytimeMinutes' => $totalPlaytime,
            'totalPlaytime2WeeksMinutes' => $totalPlaytime2Weeks,
            'achievementsUnlocked' => $achievementsUnlocked,
            'achievementsTotal' => $achievementsTotal,
            'games' => array_slice($games, 0, 20),
        ];
        if ($partial) {
            $data['_partialError'] = 'Certaines données Steam sont indisponibles.';
        }
        return $data;
    }
}
