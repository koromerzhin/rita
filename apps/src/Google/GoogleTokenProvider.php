<?php

declare(strict_types=1);

namespace App\Google;

use App\Settings\SettingsService;
use Symfony\Contracts\HttpClient\HttpClientInterface;
use Symfony\Contracts\HttpClient\ResponseInterface;

class GoogleTokenProvider
{
    public const REDIRECT_URI = 'https://rita.traefik.me/auth/google/callback';
    public const SCOPES = [
        'https://www.googleapis.com/auth/gmail.readonly',
        'https://www.googleapis.com/auth/calendar.readonly',
    ];

    private const TOKEN_URL = 'https://oauth2.googleapis.com/token';

    public function __construct(
        private readonly HttpClientInterface $httpClient,
        private readonly SettingsService $settings,
    ) {
    }

    public function isClientConfigured(): bool
    {
        return (bool) $this->settings->getSecret('google_client_id')
            && (bool) $this->settings->getSecret('google_client_secret');
    }

    public function isConnected(): bool
    {
        return (bool) $this->settings->getSecret('google_refresh_token');
    }

    public function buildAuthUrl(string $state): string
    {
        return 'https://accounts.google.com/o/oauth2/v2/auth?' . http_build_query([
            'client_id' => (string) $this->settings->getSecret('google_client_id'),
            'redirect_uri' => self::REDIRECT_URI,
            'response_type' => 'code',
            'scope' => implode(' ', self::SCOPES),
            'access_type' => 'offline',
            'prompt' => 'consent',
            'include_granted_scopes' => 'true',
            'state' => $state,
        ], '', '&', PHP_QUERY_RFC3986);
    }

    public function exchangeCode(string $code): void
    {
        $data = $this->postToken([
            'client_id' => (string) $this->settings->getSecret('google_client_id'),
            'client_secret' => (string) $this->settings->getSecret('google_client_secret'),
            'code' => $code,
            'grant_type' => 'authorization_code',
            'redirect_uri' => self::REDIRECT_URI,
        ]);

        $secrets = [
            'google_access_token' => (string) ($data['access_token'] ?? ''),
            'google_token_expires_at' => (string) (time() + (int) ($data['expires_in'] ?? 3600)),
        ];
        if (!empty($data['refresh_token'])) {
            $secrets['google_refresh_token'] = (string) $data['refresh_token'];
        }
        $this->settings->setSecrets($secrets);

        try {
            $profile = $this->authenticatedGet('https://gmail.googleapis.com/gmail/v1/users/me/profile');
            if (!empty($profile['emailAddress'])) {
                $this->settings->update(['googleEmail' => (string) $profile['emailAddress']]);
            }
        } catch (\Throwable) {
            // Email non critique : le consentement OAuth a réussi.
        }
    }

    public function getValidAccessToken(): ?string
    {
        if (!$this->isConnected()) {
            return null;
        }
        $token = $this->settings->getSecret('google_access_token');
        $expiresAt = (int) ($this->settings->getSecret('google_token_expires_at') ?? '0');
        if ($token !== null && $token !== '' && $expiresAt > time() + 60) {
            return $token;
        }
        return $this->refreshAccessToken();
    }

    public function listCalendarEvents(string $timeMin, string $timeMax, int $maxResults = 250): array
    {
        if (!$this->isConnected()) {
            return [];
        }
        try {
            $res = $this->authenticatedGet('https://www.googleapis.com/calendar/v3/calendars/primary/events', [
                'timeMin' => $timeMin,
                'timeMax' => $timeMax,
                'singleEvents' => 'true',
                'orderBy' => 'startTime',
                'maxResults' => $maxResults,
                'timeZone' => 'Europe/Paris',
            ]);
            return is_array($res['items'] ?? null) ? $res['items'] : [];
        } catch (\Throwable) {
            return [];
        }
    }

    public function authenticatedGet(string $url, array $query = []): array
    {
        $token = $this->getValidAccessToken();
        if ($token === null) {
            throw new GoogleAuthException('Google non connecté');
        }

        try {
            $response = $this->doGet($url, $query, $token);
            if ($response->getStatusCode() === 401) {
                $token = $this->refreshAccessToken();
                $response = $this->doGet($url, $query, $token);
            }
            if ($response->getStatusCode() >= 400) {
                throw new GoogleAuthException('Erreur Google API (HTTP ' . $response->getStatusCode() . ').');
            }
            return $response->toArray(false);
        } catch (GoogleAuthException $e) {
            throw $e;
        } catch (\Throwable $e) {
            throw new GoogleAuthException('Erreur réseau lors de l\'appel Google API.', 0, $e);
        }
    }

    public function revoke(): void
    {
        $token = $this->settings->getSecret('google_refresh_token')
            ?? $this->settings->getSecret('google_access_token');
        if ($token !== null && $token !== '') {
            try {
                $this->httpClient->request('POST', 'https://oauth2.googleapis.com/revoke', [
                    'body' => ['token' => $token],
                ])->getStatusCode();
            } catch (\Throwable) {
                // Best-effort
            }
        }
        $this->settings->clearSecrets(['google_access_token', 'google_refresh_token']);
        $this->settings->update(['googleEmail' => null]);
    }

    private function refreshAccessToken(): string
    {
        $refreshToken = (string) $this->settings->getSecret('google_refresh_token');
        try {
            $data = $this->postToken([
                'client_id' => (string) $this->settings->getSecret('google_client_id'),
                'client_secret' => (string) $this->settings->getSecret('google_client_secret'),
                'refresh_token' => $refreshToken,
                'grant_type' => 'refresh_token',
            ], true);
        } catch (GoogleAuthException $e) {
            throw $e;
        }

        $secrets = [
            'google_access_token' => (string) ($data['access_token'] ?? ''),
            'google_token_expires_at' => (string) (time() + (int) ($data['expires_in'] ?? 3600)),
        ];
        $this->settings->setSecrets($secrets);
        return $secrets['google_access_token'];
    }

    private function postToken(array $body, bool $isRefresh = false): array
    {
        try {
            $response = $this->httpClient->request('POST', self::TOKEN_URL, ['body' => $body]);
            $status = $response->getStatusCode();
            $data = json_decode($response->getContent(false), true) ?: [];
            if ($status >= 400) {
                if ($isRefresh && in_array($status, [400, 401], true) && ($data['error'] ?? '') === 'invalid_grant') {
                    $this->settings->clearSecrets(['google_access_token', 'google_refresh_token']);
                    throw new GoogleAuthException('Connexion Google expirée : reconnectez Google dans Réglages.');
                }
                throw new GoogleAuthException('Échec OAuth Google (HTTP ' . $status . '). Vérifiez le client OAuth et reconnectez-vous.');
            }
            return is_array($data) ? $data : [];
        } catch (GoogleAuthException $e) {
            throw $e;
        } catch (\Throwable $e) {
            throw new GoogleAuthException('Impossible de joindre le serveur OAuth Google.', 0, $e);
        }
    }

    private function doGet(string $url, array $query, string $token): ResponseInterface
    {
        return $this->httpClient->request('GET', $url, [
            'query' => $query,
            'headers' => ['Authorization' => 'Bearer ' . $token],
        ]);
    }
}
