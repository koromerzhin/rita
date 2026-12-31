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
        'https://www.googleapis.com/auth/contacts.readonly',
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

    public function getAccounts(): array
    {
        return $this->settings->getGoogleAccounts();
    }

    public function isConnected(): bool
    {
        foreach ($this->getAccounts() as $acc) {
            if (($acc['connected'] ?? false) && !empty($acc['refreshToken'])) {
                return true;
            }
        }
        return false;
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

    public function exchangeCode(string $code): string
    {
        $data = $this->postToken([
            'client_id' => (string) $this->settings->getSecret('google_client_id'),
            'client_secret' => (string) $this->settings->getSecret('google_client_secret'),
            'code' => $code,
            'grant_type' => 'authorization_code',
            'redirect_uri' => self::REDIRECT_URI,
        ]);

        $accessToken = (string) ($data['access_token'] ?? '');
        $expiresIn = (int) ($data['expires_in'] ?? 3600);
        $refreshToken = (string) ($data['refresh_token'] ?? '');

        $email = '';
        try {
            $profile = $this->doGet('https://gmail.googleapis.com/gmail/v1/users/me/profile', [], $accessToken);
            $profileData = $profile->toArray(false);
            $email = (string) ($profileData['emailAddress'] ?? '');
        } catch (\Throwable) {
            // Email non critique
        }

        $account = [
            'email' => $email !== '' ? $email : 'compte-' . bin2hex(random_bytes(4)),
            'accessToken' => $accessToken,
            'refreshToken' => $refreshToken,
            'expiresAt' => time() + $expiresIn,
            'connected' => true,
        ];

        // Si refresh_token non renvoyé (compte déjà autorisé), conserver l'ancien
        if ($refreshToken === '') {
            $existing = $this->settings->getGoogleAccountByEmail($account['email']);
            if (is_array($existing) && !empty($existing['refreshToken'])) {
                $account['refreshToken'] = $existing['refreshToken'];
            }
        }

        $this->settings->addGoogleAccount($account);

        return $account['email'];
    }

    public function getValidAccessToken(?string $email = null): ?string
    {
        $account = $email !== null
            ? $this->settings->getGoogleAccountByEmail($email)
            : $this->firstConnectedAccount();

        if (!is_array($account) || empty($account['refreshToken'])) {
            return null;
        }

        $token = (string) ($account['accessToken'] ?? '');
        $expiresAt = (int) ($account['expiresAt'] ?? 0);
        if ($token !== '' && $expiresAt > time() + 60) {
            return $token;
        }
        return $this->refreshAccessTokenForAccount((string) $account['email']);
    }

    /**
     * Liste tous les calendriers de tous les comptes Google connectés (ou d'un compte).
     * @return list<array{id:string,summary:string,primary:bool,backgroundColor:?string,account:string}>
     */
    public function listCalendars(?string $email = null): array
    {
        $accounts = $email !== null
            ? [$this->settings->getGoogleAccountByEmail($email)]
            : $this->getAccounts();

        $all = [];
        foreach ($accounts as $acc) {
            if (!is_array($acc) || empty($acc['refreshToken'])) {
                continue;
            }
            $accEmail = (string) ($acc['email'] ?? '');
            try {
                $res = $this->authenticatedGetForAccount($accEmail, 'https://www.googleapis.com/calendar/v3/users/me/calendarList', [
                    'minAccessRole' => 'reader',
                    'showDeleted' => 'false',
                    'showHidden' => 'false',
                ]);
                foreach (is_array($res['items'] ?? null) ? $res['items'] : [] as $cal) {
                    $id = (string) ($cal['id'] ?? '');
                    if ($id === '') {
                        continue;
                    }
                    $all[] = [
                        'id' => $id,
                        'summary' => (string) ($cal['summary'] ?? $id),
                        'primary' => (bool) ($cal['primary'] ?? false),
                        'backgroundColor' => isset($cal['backgroundColor']) ? (string) $cal['backgroundColor'] : null,
                        'account' => $accEmail,
                    ];
                }
            } catch (\Throwable) {
                // ignorer les erreurs par compte
            }
        }
        return $all;
    }

    public function listCalendarEvents(?string $email = null, string $timeMin = '', string $timeMax = '', int $maxResults = 250): array
    {
        $accounts = $email !== null
            ? [$this->settings->getGoogleAccountByEmail($email)]
            : $this->getAccounts();

        $calendars = $this->listCalendars($email);
        // Si aucun calendrier récupéré, retomber sur primary (rétrocompat).
        if ($calendars === []) {
            foreach ($accounts as $acc) {
                if (is_array($acc) && !empty($acc['refreshToken'])) {
                    $calendars[] = ['id' => 'primary', 'summary' => 'Principal', 'primary' => true, 'backgroundColor' => null, 'account' => (string) ($acc['email'] ?? '')];
                }
            }
        }

        $all = [];
        foreach ($calendars as $cal) {
            $calId = (string) ($cal['id'] ?? '');
            $accEmail = (string) ($cal['account'] ?? '');
            if ($calId === '' || $accEmail === '') {
                continue;
            }
            try {
                $res = $this->authenticatedGetForAccount($accEmail, 'https://www.googleapis.com/calendar/v3/calendars/' . rawurlencode($calId) . '/events', [
                    'timeMin' => $timeMin,
                    'timeMax' => $timeMax,
                    'singleEvents' => 'true',
                    'orderBy' => 'startTime',
                    'maxResults' => $maxResults,
                    'timeZone' => 'Europe/Paris',
                ]);
                foreach (is_array($res['items'] ?? null) ? $res['items'] : [] as $item) {
                    $item['_account'] = $accEmail;
                    $item['_calendar'] = (string) ($cal['summary'] ?? $calId);
                    $item['_calendarId'] = $calId;
                    if (isset($cal['backgroundColor'])) {
                        $item['_color'] = $cal['backgroundColor'];
                    }
                    $all[] = $item;
                }
            } catch (\Throwable) {
                // ignorer les erreurs par calendrier
            }
        }
        return $all;
    }

    public function listContacts(?string $email = null): array
    {
        $accounts = $email !== null
            ? [$this->settings->getGoogleAccountByEmail($email)]
            : $this->getAccounts();

        $all = [];
        foreach ($accounts as $acc) {
            if (!is_array($acc) || empty($acc['refreshToken'])) {
                continue;
            }
            $accEmail = (string) ($acc['email'] ?? '');
            try {
                $pageToken = null;
                do {
                    $query = [
                        'personFields' => 'names,birthdays,photos,emailAddresses,phoneNumbers,organizations',
                        'pageSize' => 1000,
                        'sortOrder' => 'FIRST_NAME_ASCENDING',
                    ];
                    if ($pageToken !== null) {
                        $query['pageToken'] = $pageToken;
                    }
                    $res = $this->authenticatedGetForAccount($accEmail, 'https://people.googleapis.com/v1/people/me/connections', $query);
                    foreach (is_array($res['connections'] ?? null) ? $res['connections'] : [] as $person) {
                        $name = '';
                        if (isset($person['names'][0]['displayName'])) {
                            $name = (string) $person['names'][0]['displayName'];
                        }
                        $photo = null;
                        if (isset($person['photos'][0]['url'])) {
                            $photo = (string) $person['photos'][0]['url'];
                        }
                        $emails = [];
                        foreach (is_array($person['emailAddresses'] ?? null) ? $person['emailAddresses'] : [] as $e) {
                            if (isset($e['value'])) {
                                $emails[] = (string) $e['value'];
                            }
                        }
                        $phones = [];
                        foreach (is_array($person['phoneNumbers'] ?? null) ? $person['phoneNumbers'] : [] as $ph) {
                            if (isset($ph['value'])) {
                                $phones[] = (string) $ph['value'];
                            }
                        }
                        $org = null;
                        if (isset($person['organizations'][0]['name'])) {
                            $org = (string) $person['organizations'][0]['name'];
                        }
                        $birthdays = [];
                        foreach (is_array($person['birthdays'] ?? null) ? $person['birthdays'] : [] as $bd) {
                            $date = $bd['date'] ?? null;
                            if (!is_array($date)) {
                                continue;
                            }
                            $month = (int) ($date['month'] ?? 0);
                            $day = (int) ($date['day'] ?? 0);
                            if ($month < 1 || $month > 12 || $day < 1 || $day > 31) {
                                continue;
                            }
                            $year = isset($date['year']) ? (int) $date['year'] : null;
                            $birthdays[] = [
                                'month' => $month,
                                'day' => $day,
                                'year' => $year,
                            ];
                        }
                        if ($birthdays === []) {
                            continue;
                        }
                        $all[] = [
                            'name' => $name !== '' ? $name : '(sans nom)',
                            'photo' => $photo,
                            'birthdays' => $birthdays,
                            'emails' => $emails,
                            'phones' => $phones,
                            'organization' => $org,
                            'account' => $accEmail,
                        ];
                    }
                    $pageToken = isset($res['nextPageToken']) && is_string($res['nextPageToken']) ? $res['nextPageToken'] : null;
                } while ($pageToken !== null);
            } catch (\Throwable) {
                // Ignorer les erreurs par compte
            }
        }
        return $all;
    }

    public function authenticatedGetForAccount(string $email, string $url, array $query = []): array
    {
        $token = $this->getValidAccessToken($email);
        if ($token === null) {
            throw new GoogleAuthException('Google non connecté (' . $email . ')');
        }

        try {
            $response = $this->doGet($url, $query, $token);
            if ($response->getStatusCode() === 401) {
                $token = $this->refreshAccessTokenForAccount($email);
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

    public function authenticatedGet(string $url, array $query = []): array
    {
        $account = $this->firstConnectedAccount();
        if (!is_array($account)) {
            throw new GoogleAuthException('Google non connecté');
        }
        return $this->authenticatedGetForAccount((string) $account['email'], $url, $query);
    }

    public function revokeAccount(string $email): void
    {
        $account = $this->settings->getGoogleAccountByEmail($email);
        if (is_array($account)) {
            $token = $account['refreshToken'] ?? $account['accessToken'] ?? '';
            if ($token !== '') {
                try {
                    $this->httpClient->request('POST', 'https://oauth2.googleapis.com/revoke', [
                        'body' => ['token' => $token],
                    ])->getStatusCode();
                } catch (\Throwable) {
                    // Best-effort
                }
            }
        }
        $this->settings->removeGoogleAccount($email);
    }

    public function revoke(): void
    {
        foreach ($this->getAccounts() as $acc) {
            $this->revokeAccount((string) ($acc['email'] ?? ''));
        }
    }

    private function firstConnectedAccount(): ?array
    {
        foreach ($this->getAccounts() as $acc) {
            if (($acc['connected'] ?? false) && !empty($acc['refreshToken'])) {
                return $acc;
            }
        }
        return null;
    }

    private function refreshAccessTokenForAccount(string $email): string
    {
        $account = $this->settings->getGoogleAccountByEmail($email);
        if (!is_array($account) || empty($account['refreshToken'])) {
            throw new GoogleAuthException('Compte Google introuvable : ' . $email);
        }

        try {
            $data = $this->postToken([
                'client_id' => (string) $this->settings->getSecret('google_client_id'),
                'client_secret' => (string) $this->settings->getSecret('google_client_secret'),
                'refresh_token' => (string) $account['refreshToken'],
                'grant_type' => 'refresh_token',
            ], true);
        } catch (GoogleAuthException $e) {
            throw $e;
        }

        $updated = array_merge($account, [
            'accessToken' => (string) ($data['access_token'] ?? ''),
            'expiresAt' => time() + (int) ($data['expires_in'] ?? 3600),
        ]);
        $this->settings->addGoogleAccount($updated);

        return $updated['accessToken'];
    }

    private function postToken(array $body, bool $isRefresh = false): array
    {
        try {
            $response = $this->httpClient->request('POST', self::TOKEN_URL, ['body' => $body]);
            $status = $response->getStatusCode();
            $data = json_decode($response->getContent(false), true) ?: [];
            if ($status >= 400) {
                if ($isRefresh && in_array($status, [400, 401], true) && ($data['error'] ?? '') === 'invalid_grant') {
                    // Supprimer le compte dont le refresh token est invalide
                    $email = '';
                    if (isset($body['refresh_token'])) {
                        foreach ($this->getAccounts() as $acc) {
                            if (($acc['refreshToken'] ?? '') === $body['refresh_token']) {
                                $email = (string) ($acc['email'] ?? '');
                                break;
                            }
                        }
                    }
                    if ($email !== '') {
                        $this->settings->removeGoogleAccount($email);
                    }
                    throw new GoogleAuthException('Connexion Google expirée : reconnectez ce compte dans Réglages.');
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
