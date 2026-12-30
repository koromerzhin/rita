<?php
declare(strict_types=1);

namespace App\Widget\Connector;

use App\Settings\SettingsService;
use App\Widget\WidgetCacheStore;
use Symfony\Contracts\HttpClient\HttpClientInterface;
use Symfony\Contracts\HttpClient\ResponseInterface;

final class LibrariesIoConnector implements \App\Widget\WidgetConnectorInterface
{
    public function __construct(
        private readonly HttpClientInterface $httpClient,
        private readonly SettingsService $settings,
        private readonly WidgetCacheStore $cacheStore,
    ) {
    }

    public static function widgetId(): string
    {
        return 'librariesio';
    }

    public function fetch(): array
    {
        $cfg = $this->settings->getConfig();
        $key = $this->settings->getSecret('librariesio_api_key');
        $packages = is_array($cfg['trackedPackages'] ?? null) ? $cfg['trackedPackages'] : [];

        $configured = is_string($key) && $key !== '';
        if (!$configured || $packages === []) {
            return ['configured' => $configured, 'packages' => [], 'stoppedByRateLimit' => false];
        }

        $previous = [];
        $cached = $this->cacheStore->find('librariesio');
        if (is_array($cached) && is_array($cached['payload']['packages'] ?? null)) {
            foreach ($cached['payload']['packages'] as $p) {
                if (is_array($p) && isset($p['platform'], $p['name'])) {
                    $previous[(string) $p['platform'] . '/' . (string) $p['name']] = $p;
                }
            }
        }

        $result = [];
        $remaining = null;
        $reset = null;
        $rateLimited = false;
        $resumeAt = null;

        foreach (array_slice($packages, 0, 100) as $pkg) {
            if (!is_array($pkg)) {
                continue;
            }
            $platform = trim((string) ($pkg['platform'] ?? ''));
            $name = trim((string) ($pkg['name'] ?? ''));
            if ($platform === '' || $name === '') {
                continue;
            }

            $keyPrev = $platform . '/' . $name;
            $prev = $previous[$keyPrev] ?? null;

            $path = 'https://libraries.io/api/'
                . rawurlencode($platform) . '/'
                . implode('/', array_map('rawurlencode', explode('/', $name)));

            try {
                $response = $this->httpClient->request('GET', $path, [
                    'query' => ['api_key' => $key],
                ]);
                $status = $response->getStatusCode();
                $headers = $response->getHeaders(false);
                $remainingHeader = $headers['x-ratelimit-remaining'][0] ?? null;
                $resetHeader = $headers['x-ratelimit-reset'][0] ?? null;
                if ($remainingHeader !== null) {
                    $remaining = (int) $remainingHeader;
                }
                if ($resetHeader !== null) {
                    $reset = (int) $resetHeader;
                }

                if ($status >= 400) {
                    if (in_array($status, [401, 403], true)) {
                        throw new \RuntimeException('Clé API Libraries.io invalide ou refusée (HTTP ' . $status . ')');
                    }
                    if ($status === 404) {
                        // conserve la version précédente si présente
                        if (is_array($prev)) {
                            $result[] = $prev;
                        }
                        continue;
                    }
                    if ($status === 429) {
                        $rateLimited = true;
                        if ($reset !== null && $reset > 0) {
                            $resumeAt = (new \DateTimeImmutable('@' . $reset))
                                ->setTimezone(new \DateTimeZone('Europe/Paris'))
                                ->format('H:i');
                        }
                        // conserver packages non encore rafraîchis depuis le cache précédent
                        $doneKeys = [];
                        foreach ($result as $r) {
                            if (is_array($r)) {
                                $doneKeys[(string) $r['platform'] . '/' . (string) $r['name']] = true;
                            }
                        }
                        foreach ($packages as $p2) {
                            if (!is_array($p2)) {
                                continue;
                            }
                            $k2 = trim((string) ($p2['platform'] ?? '')) . '/' . trim((string) ($p2['name'] ?? ''));
                            if (isset($doneKeys[$k2])) {
                                continue;
                            }
                            if (isset($previous[$k2]) && is_array($previous[$k2])) {
                                $result[] = $previous[$k2];
                            }
                        }
                        break;
                    }
                    // autre erreur HTTP : on continue sans faire planter le lot
                    if (is_array($prev)) {
                        $result[] = $prev;
                    }
                    continue;
                }

                $data = $response->toArray(false);
                if (!is_array($data)) {
                    $data = [];
                }

                $latestVersion = $data['latest_release_number'] ?? $data['latest_stable_release_number'] ?? null;
                $latestStable = $data['latest_stable_release_number'] ?? null;
                $latestReleaseAt = null;
                if (!empty($data['latest_release_published_at'])) {
                    try {
                        $latestReleaseAt = (new \DateTimeImmutable((string) $data['latest_release_published_at']))->format(DATE_ATOM);
                    } catch (\Throwable) {
                        $latestReleaseAt = null;
                    }
                }

                $prevVersion = is_array($prev) ? ($prev['latestVersion'] ?? null) : null;
                $changed = $prevVersion !== null && $prevVersion !== $latestVersion;

                $mapped = [
                    'platform' => $platform,
                    'name' => $name,
                    'description' => (string) ($data['description'] ?? ''),
                    'latestVersion' => $latestVersion,
                    'latestStableVersion' => $latestStable,
                    'latestReleaseAtIso' => $latestReleaseAt,
                    'stars' => (int) ($data['stars'] ?? 0),
                    'status' => $data['status'] ?? null,
                    'packageManagerUrl' => (string) ($data['package_manager_url'] ?? ('https://libraries.io/' . $platform . '/' . $name)),
                    'repositoryUrl' => $data['repository_url'] ?? null,
                    'changedSinceLastCheck' => $changed,
                ];
                $result[] = $mapped;

                if ($remaining !== null && $remaining <= 2) {
                    $rateLimited = true;
                    if ($reset !== null && $reset > 0) {
                        $resumeAt = (new \DateTimeImmutable('@' . $reset))
                            ->setTimezone(new \DateTimeZone('Europe/Paris'))
                            ->format('H:i');
                    }
                    $doneKeys = [];
                    foreach ($result as $r) {
                        if (is_array($r)) {
                            $doneKeys[(string) $r['platform'] . '/' . (string) $r['name']] = true;
                        }
                    }
                    foreach ($packages as $p2) {
                        if (!is_array($p2)) {
                            continue;
                        }
                        $k2 = trim((string) ($p2['platform'] ?? '')) . '/' . trim((string) ($p2['name'] ?? ''));
                        if (isset($doneKeys[$k2])) {
                            continue;
                        }
                        if (isset($previous[$k2]) && is_array($previous[$k2])) {
                            $result[] = $previous[$k2];
                        }
                    }
                    break;
                }
            } catch (\Symfony\Contracts\HttpClient\Exception\ExceptionInterface $e) {
                throw new \RuntimeException('Impossible de joindre Libraries.io');
            }
        }

        // sort by latestReleaseAtIso desc, null last
        usort($result, static function (array $a, array $b): int {
            $da = $a['latestReleaseAtIso'] ?? null;
            $db = $b['latestReleaseAtIso'] ?? null;
            if ($da === null && $db === null) {
                return 0;
            }
            if ($da === null) {
                return 1;
            }
            if ($db === null) {
                return -1;
            }
            return strcmp($db, $da);
        });

        $out = [
            'configured' => true,
            'packages' => $result,
            'stoppedByRateLimit' => $rateLimited,
        ];
        if ($rateLimited) {
            $hour = $resumeAt ?? 'plus tard';
            $out['_partialError'] = 'Quota Libraries.io atteint, reprise à ' . $hour . ' (packages non consultés affichés depuis le cache précédent)';
        }

        return $out;
    }
}
