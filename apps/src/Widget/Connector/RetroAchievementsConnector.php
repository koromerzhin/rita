<?php
declare(strict_types=1);

namespace App\Widget\Connector;

use App\Settings\SettingsService;
use Symfony\Contracts\HttpClient\HttpClientInterface;

final class RetroAchievementsConnector implements \App\Widget\WidgetConnectorInterface
{
    private const UA = 'Rita/1.0 (https://github.com/koromerzhin/rita)';
    private const BASE = 'https://retroachievements.org/API';
    private const MEDIA = 'https://media.retroachievements.org';

    public function __construct(
        private readonly HttpClientInterface $httpClient,
        private readonly SettingsService $settings,
    ) {
    }

    public static function widgetId(): string
    {
        return 'retroachievements';
    }

    public function fetch(): array
    {
        $cfg = $this->settings->getConfig();
        $username = trim((string) ($cfg['retroachievementsUsername'] ?? ''));
        $key = $this->settings->getSecret('retroachievements_api_key');

        if ($username === '' || $key === null || $key === '') {
            return ['configured' => false];
        }

        $partial = false;

        // Profile
        $profile = null;
        try {
            $res = $this->httpClient->request('GET', self::BASE . '/API_GetUserProfile.php', [
                'query' => ['u' => $username, 'y' => $key],
                'headers' => ['User-Agent' => self::UA],
            ]);
            if ($res->getStatusCode() < 400) {
                $j = $res->toArray(false);
                $pic = (string) ($j['UserPic'] ?? '');
                $profile = [
                    'user' => (string) ($j['User'] ?? $username),
                    'ulid' => (string) ($j['ULID'] ?? ''),
                    'avatarUrl' => $pic !== '' ? 'https://retroachievements.org' . $pic : null,
                    'memberSince' => isset($j['MemberSince']) ? (string) $j['MemberSince'] : null,
                    'richPresence' => (string) ($j['RichPresenceMsg'] ?? ''),
                    'lastGameId' => isset($j['LastGameID']) ? (int) $j['LastGameID'] : null,
                    'contribCount' => (int) ($j['ContribCount'] ?? 0),
                ];
            } else {
                $partial = true;
            }
        } catch (\Throwable) {
            $partial = true;
        }
        if ($profile === null) {
            $profile = ['user' => $username, 'ulid' => '', 'avatarUrl' => null, 'memberSince' => null, 'richPresence' => '', 'lastGameId' => null, 'contribCount' => 0];
        }

        // Points
        $points = 0;
        $softcorePoints = 0;
        try {
            $res = $this->httpClient->request('GET', self::BASE . '/API_GetUserPoints.php', [
                'query' => ['u' => $username, 'y' => $key],
                'headers' => ['User-Agent' => self::UA],
            ]);
            if ($res->getStatusCode() < 400) {
                $j = $res->toArray(false);
                $points = (int) ($j['Points'] ?? 0);
                $softcorePoints = (int) ($j['SoftcorePoints'] ?? 0);
            }
        } catch (\Throwable) {
            // points optional
        }

        // Recently played games
        $recentlyPlayed = [];
        try {
            $res = $this->httpClient->request('GET', self::BASE . '/API_GetUserRecentlyPlayedGames.php', [
                'query' => ['u' => $username, 'y' => $key, 'c' => 10],
                'headers' => ['User-Agent' => self::UA],
            ]);
            if ($res->getStatusCode() < 400) {
                $j = $res->toArray(false);
                if (is_array($j)) {
                    foreach ($j as $g) {
                        if (!is_array($g)) {
                            continue;
                        }
                        $icon = (string) ($g['ImageIcon'] ?? '');
                        $recentlyPlayed[] = [
                            'gameId' => (int) ($g['GameID'] ?? 0),
                            'title' => (string) ($g['Title'] ?? ''),
                            'consoleName' => (string) ($g['ConsoleName'] ?? ''),
                            'imageIcon' => $icon !== '' ? self::MEDIA . $icon : null,
                            'lastPlayed' => isset($g['LastPlayed']) ? (string) $g['LastPlayed'] : null,
                            'numPossible' => (int) ($g['NumPossibleAchievements'] ?? 0),
                            'numAchieved' => (int) ($g['NumAchieved'] ?? 0),
                            'numAchievedHardcore' => (int) ($g['NumAchievedHardcore'] ?? 0),
                            'possibleScore' => (int) ($g['PossibleScore'] ?? 0),
                            'scoreAchieved' => (int) ($g['ScoreAchieved'] ?? 0),
                        ];
                    }
                }
            } else {
                $partial = true;
            }
        } catch (\Throwable) {
            $partial = true;
        }

        // Recent achievements (last 7 days)
        $recentAchievements = [];
        try {
            $res = $this->httpClient->request('GET', self::BASE . '/API_GetUserRecentAchievements.php', [
                'query' => ['u' => $username, 'y' => $key, 'm' => 10080],
                'headers' => ['User-Agent' => self::UA],
            ]);
            if ($res->getStatusCode() < 400) {
                $j = $res->toArray(false);
                if (is_array($j)) {
                    foreach ($j as $a) {
                        if (!is_array($a)) {
                            continue;
                        }
                        $gameIcon = (string) ($a['GameIcon'] ?? '');
                        $badgeUrl = (string) ($a['BadgeURL'] ?? '');
                        $recentAchievements[] = [
                            'date' => isset($a['Date']) ? (string) $a['Date'] : null,
                            'hardcore' => (bool) ($a['HardcoreMode'] ?? false),
                            'achievementId' => (int) ($a['AchievementID'] ?? 0),
                            'title' => (string) ($a['Title'] ?? ''),
                            'description' => (string) ($a['Description'] ?? ''),
                            'points' => (int) ($a['Points'] ?? 0),
                            'trueRatio' => (int) ($a['TrueRatio'] ?? 0),
                            'type' => $a['Type'] ?? null,
                            'author' => (string) ($a['Author'] ?? ''),
                            'gameTitle' => (string) ($a['GameTitle'] ?? ''),
                            'gameId' => (int) ($a['GameID'] ?? 0),
                            'consoleName' => (string) ($a['ConsoleName'] ?? ''),
                            'gameIcon' => $gameIcon !== '' ? self::MEDIA . $gameIcon : null,
                            'badgeUrl' => $badgeUrl !== '' ? self::MEDIA . $badgeUrl : null,
                        ];
                    }
                }
            }
        } catch (\Throwable) {
            // achievements optional
        }

        $data = [
            'configured' => true,
            'user' => $profile['user'],
            'profile' => $profile,
            'points' => $points,
            'softcorePoints' => $softcorePoints,
            'recentlyPlayed' => $recentlyPlayed,
            'recentAchievements' => $recentAchievements,
        ];

        if ($partial) {
            $data['_partialError'] = 'Certaines données RetroAchievements sont indisponibles.';
        }

        return $data;
    }
}
