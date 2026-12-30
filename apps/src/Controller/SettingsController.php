<?php

declare(strict_types=1);

namespace App\Controller;

use App\GitHub\GitHubApiException;
use App\GitHub\GitHubClient;
use App\Google\GoogleTokenProvider;
use App\Settings\GoogleClientJsonParser;
use App\Settings\SettingsService;
use InvalidArgumentException;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Contracts\HttpClient\Exception\TransportExceptionInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;

final class SettingsController extends AbstractController
{
    public function __construct(
        private readonly SettingsService $settings,
        private readonly GoogleTokenProvider $google,
        private readonly GitHubClient $github,
        private readonly HttpClientInterface $httpClient,
    ) {
    }

    #[Route('/api/settings', name: 'api_settings_get', methods: ['GET'])]
    public function get(): JsonResponse
    {
        return $this->json($this->settings->getPublic());
    }

    #[Route('/api/settings', name: 'api_settings_put', methods: ['PUT'])]
    public function update(Request $request): JsonResponse
    {
        $body = json_decode($request->getContent(), true);
        if (!is_array($body)) {
            return $this->json(['error' => 'Corps JSON invalide'], 400);
        }
        try {
            return $this->json($this->settings->update($body));
        } catch (InvalidArgumentException $e) {
            return $this->json(['error' => $e->getMessage()], 400);
        }
    }

    #[Route('/api/settings/google-client-json', name: 'api_settings_google_json', methods: ['POST'])]
    public function uploadGoogleClient(Request $request, GoogleClientJsonParser $parser): JsonResponse
    {
        try {
            $file = $request->files->get('file');
            if ($file !== null) {
                $raw = (string) file_get_contents($file->getPathname());
            } else {
                $data = json_decode($request->getContent(), true);
                if (is_array($data) && isset($data['content']) && is_string($data['content'])) {
                    $raw = $data['content'];
                } elseif (is_array($data) && (isset($data['web']) || isset($data['installed']) || isset($data['client_id']))) {
                    if (isset($data['client_id'], $data['client_secret'])) {
                        $data = ['web' => $data];
                    }
                    $raw = json_encode($data);
                } else {
                    $raw = $request->getContent();
                }
            }
            $parsed = $parser->parse($raw);
            $this->settings->setSecrets([
                'google_client_id' => $parsed['clientId'],
                'google_client_secret' => $parsed['clientSecret'],
            ]);
            return $this->json([
                'ok' => true,
                'clientId' => $parsed['clientId'],
                'redirectUri' => GoogleTokenProvider::REDIRECT_URI,
            ]);
        } catch (InvalidArgumentException $e) {
            return $this->json(['error' => $e->getMessage()], 400);
        }
    }

    #[Route('/api/settings/test/{service}', name: 'api_settings_test', methods: ['POST'])]
    public function testService(string $service): JsonResponse
    {
        return match ($service) {
            'github' => $this->testGithub(),
            'jellyfin' => $this->testJellyfin(),
            'librariesio' => $this->testLibrariesIo(),
            'roblox' => $this->testRoblox(),
            'retroachievements' => $this->testRetroAchievements(),
            default => $this->json(['error' => 'Service inconnu'], 404),
        };
    }

    #[Route('/api/integrations/status', name: 'api_integrations_status', methods: ['GET'])]
    public function integrationsStatus(): JsonResponse
    {
        $cfg = $this->settings->getConfig();
        $login = null;
        if ($this->github->isConfigured()) {
            try {
                $login = $this->github->getUserLogin();
            } catch (\Throwable) {
                $login = null;
            }
        }
        return $this->json([
            'google' => [
                'clientConfigured' => $this->google->isClientConfigured(),
                'connected' => $this->google->isConnected(),
                'email' => $cfg['googleEmail'],
                'accounts' => array_map(static fn (array $a): array => [
                    'email' => $a['email'] ?? '',
                    'connected' => (bool) ($a['connected'] ?? false),
                ], $this->google->getAccounts()),
            ],
            'github' => [
                'configured' => $this->github->isConfigured(),
                'login' => $login,
            ],
            'jellyfin' => [
                'configured' => $cfg['jellyfinUrl'] !== '' && (bool) $this->settings->getSecret('jellyfin_api_key'),
            ],
            'librariesio' => [
                'configured' => (bool) $this->settings->getSecret('librariesio_api_key'),
            ],
        ]);
    }

    #[Route('/api/github/repos', name: 'api_github_repos', methods: ['GET'])]
    public function githubRepos(): JsonResponse
    {
        if (!$this->github->isConfigured()) {
            return $this->json(['error' => 'Token GitHub non configuré'], 400);
        }
        try {
            return $this->json(array_values($this->github->listRepos()));
        } catch (GitHubApiException $e) {
            return $this->json(['error' => $e->getMessage()], 502);
        }
    }

    #[Route('/api/weather/cities', name: 'api_weather_cities', methods: ['GET'])]
    public function weatherCities(Request $request): JsonResponse
    {
        $q = trim((string) $request->query->get('q', ''));
        if (mb_strlen($q) < 2) {
            return $this->json([]);
        }
        try {
            $res = $this->httpClient->request('GET', 'https://geocoding-api.open-meteo.com/v1/search', [
                'query' => ['name' => $q, 'count' => 8, 'language' => 'fr', 'format' => 'json'],
            ])->toArray(false);
        } catch (\Throwable) {
            return $this->json([]);
        }
        $out = [];
        foreach (($res['results'] ?? []) as $r) {
            $out[] = [
                'id' => $r['id'] ?? null,
                'name' => (string) ($r['name'] ?? ''),
                'admin1' => $r['admin1'] ?? '',
                'country' => (string) ($r['country'] ?? ''),
                'latitude' => (float) ($r['latitude'] ?? 0),
                'longitude' => (float) ($r['longitude'] ?? 0),
                'timezone' => (string) ($r['timezone'] ?? 'Europe/Paris'),
            ];
        }
        return $this->json($out);
    }

    #[Route('/api/librariesio/search', name: 'api_librariesio_search', methods: ['GET'])]
    public function librariesSearch(Request $request): JsonResponse
    {
        $key = $this->settings->getSecret('librariesio_api_key');
        if ($key === null || $key === '') {
            return $this->json(['error' => 'Clé API Libraries.io non configurée'], 503);
        }
        $q = trim((string) $request->query->get('q', ''));
        if ($q === '') {
            return $this->json([]);
        }
        try {
            $rows = $this->httpClient->request('GET', 'https://libraries.io/api/search', [
                'query' => ['q' => $q, 'api_key' => $key, 'per_page' => 8],
            ])->toArray(false);
        } catch (\Throwable) {
            return $this->json(['error' => 'Recherche Libraries.io indisponible'], 502);
        }
        if (!is_array($rows)) {
            return $this->json([]);
        }
        $out = [];
        foreach ($rows as $r) {
            if (is_array($r) && isset($r['name'], $r['platform'])) {
                $out[] = [
                    'platform' => (string) $r['platform'],
                    'name' => (string) $r['name'],
                    'description' => isset($r['description']) ? (string) $r['description'] : null,
                    'latest_release_number' => isset($r['latest_release_number']) ? (string) $r['latest_release_number'] : null,
                ];
            }
        }
        return $this->json($out);
    }

    #[Route('/api/jellyfin/image/{itemId}', name: 'api_jellyfin_image', requirements: ['itemId' => '[A-Za-z0-9\-]+'], methods: ['GET'])]
    public function jellyfinImage(string $itemId, Request $request): Response
    {
        if (!preg_match('/^[A-Za-z0-9\-]+$/', $itemId)) {
            return new Response('', 404);
        }
        $url = rtrim((string) $this->settings->getConfig()['jellyfinUrl'], '/');
        $key = $this->settings->getSecret('jellyfin_api_key');
        if ($url === '' || $key === null || $key === '') {
            return new Response('', 404);
        }
        $width = max(32, min(800, (int) $request->query->get('width', 300)));
        try {
            $res = $this->httpClient->request('GET', $url . '/Items/' . $itemId . '/Images/Primary', [
                'query' => ['maxWidth' => $width],
                'headers' => ['X-Emby-Token' => $key, 'Authorization' => 'MediaBrowser Token="' . $key . '"'],
            ]);
            if ($res->getStatusCode() !== 200) {
                return new Response('', 404);
            }
            $headers = $res->getHeaders(false);
            return new Response($res->getContent(false), 200, [
                'Content-Type' => $headers['content-type'][0] ?? 'image/jpeg',
                'Cache-Control' => 'private, max-age=86400',
            ]);
        } catch (\Throwable) {
            return new Response('', 404);
        }
    }

    private function testGithub(): JsonResponse
    {
        if (!$this->github->isConfigured()) {
            return $this->json(['ok' => false, 'message' => 'Token non renseigné']);
        }
        try {
            $user = $this->github->get('/user');
            $login = (string) ($user['login'] ?? '');
            return $this->json(['ok' => true, 'message' => 'Connecté en tant que ' . $login]);
        } catch (GitHubApiException $e) {
            return $this->json(['ok' => false, 'message' => $e->getMessage()]);
        }
    }

    private function testJellyfin(): JsonResponse
    {
        $url = rtrim((string) $this->settings->getConfig()['jellyfinUrl'], '/');
        $key = $this->settings->getSecret('jellyfin_api_key');
        if ($url === '' || $key === null || $key === '') {
            return $this->json(['ok' => false, 'message' => 'URL ou clé API Jellyfin manquante']);
        }
        try {
            $res = $this->httpClient->request('GET', $url . '/System/Info', [
                'headers' => ['X-Emby-Token' => $key, 'Authorization' => 'MediaBrowser Token="' . $key . '"'],
            ]);
            if ($res->getStatusCode() === 200) {
                $info = $res->toArray(false);
                return $this->json(['ok' => true, 'message' => 'Serveur ' . ($info['ServerName'] ?? 'Jellyfin') . ' (v' . ($info['Version'] ?? '?') . ') joignable']);
            }
            return $this->json(['ok' => false, 'message' => 'Jellyfin a répondu HTTP ' . $res->getStatusCode() . ' (vérifiez la clé API)']);
        } catch (TransportExceptionInterface) {
            return $this->json(['ok' => false, 'message' => 'Serveur Jellyfin injoignable depuis Docker (délai dépassé ou hôte invalide)']);
        } catch (\Throwable) {
            return $this->json(['ok' => false, 'message' => 'Erreur de connexion au serveur Jellyfin']);
        }
    }

    private function testLibrariesIo(): JsonResponse
    {
        $key = $this->settings->getSecret('librariesio_api_key');
        if ($key === null || $key === '') {
            return $this->json(['ok' => false, 'message' => 'Clé API manquante']);
        }
        try {
            $res = $this->httpClient->request('GET', 'https://libraries.io/api/search', [
                'query' => ['q' => 'vue', 'api_key' => $key, 'per_page' => 1],
            ]);
            $status = $res->getStatusCode();
            $headers = $res->getHeaders(false);
            if ($status === 200) {
                $remaining = isset($headers['x-ratelimit-remaining'][0]) ? (int) $headers['x-ratelimit-remaining'][0] : null;
                $payload = ['ok' => true, 'message' => 'Clé valide'];
                if ($remaining !== null) {
                    $payload['rateLimitRemaining'] = $remaining;
                }
                return $this->json($payload);
            }
            if (in_array($status, [401, 403], true)) {
                return $this->json(['ok' => false, 'message' => 'Clé API invalide']);
            }
            if ($status === 429) {
                return $this->json(['ok' => false, 'message' => 'Quota Libraries.io dépassé']);
            }
            return $this->json(['ok' => false, 'message' => 'Libraries.io a répondu HTTP ' . $status]);
        } catch (\Throwable) {
            return $this->json(['ok' => false, 'message' => 'Libraries.io injoignable (erreur réseau)']);
        }
    }

    private function testRoblox(): JsonResponse
    {
        $cfg = $this->settings->getConfig();
        $username = trim((string) ($cfg['robloxUsername'] ?? ''));
        if ($username === '') {
            return $this->json(['ok' => false, 'message' => 'Pseudo Roblox non configuré']);
        }
        try {
            $res = $this->httpClient->request('POST', 'https://users.roblox.com/v1/usernames/users', [
                'json' => ['usernames' => [$username], 'excludeBannedUsers' => false],
            ]);
            $status = $res->getStatusCode();
            if ($status >= 400) {
                return $this->json(['ok' => false, 'message' => 'Roblox a répondu HTTP ' . $status]);
            }
            $j = $res->toArray(false);
            if (!isset($j['data'][0]['id'])) {
                return $this->json(['ok' => false, 'message' => 'Utilisateur introuvable']);
            }
            return $this->json(['ok' => true, 'message' => 'Utilisateur Roblox trouvé']);
        } catch (\Throwable) {
            return $this->json(['ok' => false, 'message' => 'Roblox injoignable (erreur réseau)']);
        }
    }
    private function testRetroAchievements(): JsonResponse
    {
        $cfg = $this->settings->getConfig();
        $username = trim((string) ($cfg['retroachievementsUsername'] ?? ''));
        $key = $this->settings->getSecret('retroachievements_api_key');
        if ($username === '' || $key === null || $key === '') {
            return $this->json(['ok' => false, 'message' => 'Pseudo ou clé API manquant']);
        }
        try {
            $res = $this->httpClient->request('GET', 'https://retroachievements.org/API/API_GetUserProfile.php', [
                'query' => ['u' => $username, 'y' => $key],
            ]);
            $status = $res->getStatusCode();
            if ($status >= 400) {
                return $this->json(['ok' => false, 'message' => 'RetroAchievements a répondu HTTP ' . $status]);
            }
            $j = $res->toArray(false);
            if (!isset($j['User'])) {
                return $this->json(['ok' => false, 'message' => 'Utilisateur introuvable']);
            }
            return $this->json(['ok' => true, 'message' => 'Connecté en tant que ' . (string) $j['User']]);
        } catch (\Throwable) {
            return $this->json(['ok' => false, 'message' => 'RetroAchievements injoignable (erreur réseau)']);
        }
    }
}
