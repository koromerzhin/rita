<?php
namespace App\Widget\Connector;

use App\Google\GoogleTokenProvider;
use Symfony\Contracts\HttpClient\HttpClientInterface;

class GmailConnector implements \App\Widget\WidgetConnectorInterface
{
    public function __construct(private GoogleTokenProvider $google, private HttpClientInterface $httpClient) {}

    public static function widgetId(): string { return 'gmail'; }

    public function fetch(): array
    {
        $accounts = $this->google->getAccounts();
        $connectedAccounts = array_values(array_filter($accounts, static fn (array $a): bool => ($a['connected'] ?? false) && !empty($a['refreshToken'])));

        if ($connectedAccounts === []) {
            return ['connected' => false, 'unreadShown' => 0, 'messages' => [], 'accounts' => []];
        }

        $allMessages = [];
        foreach ($connectedAccounts as $acc) {
            $email = (string) ($acc['email'] ?? '');
            $token = $this->google->getValidAccessToken($email);
            if ($token === null) {
                continue;
            }
            $list = [];
            try {
                $list = $this->google->authenticatedGetForAccount($email, 'https://gmail.googleapis.com/gmail/v1/users/me/messages', [
                    'q' => 'in:inbox is:unread',
                    'maxResults' => 15,
                ]);
            } catch (\Throwable) {
                continue;
            }
            $ids = $list['messages'] ?? [];
            $responses = [];
            foreach ($ids as $m) {
                $id = $m['id'];
                $headers = ['From', 'Subject', 'Date'];
                $qs = 'format=metadata&' . implode('&', array_map(fn($h) => 'metadataHeaders=' . rawurlencode($h), $headers));
                $responses[$id] = $this->httpClient->request('GET', "https://gmail.googleapis.com/gmail/v1/users/me/messages/{$id}?{$qs}", [
                    'headers' => ['Authorization' => 'Bearer ' . $token],
                ]);
            }
            foreach ($responses as $id => $response) {
                try {
                    if ($response->getStatusCode() !== 200) {
                        continue;
                    }
                    $json = $response->toArray(false);
                } catch (\Throwable) {
                    continue;
                }
                $threadId = $json['threadId'] ?? $id;
                $hdr = [];
                foreach (($json['payload']['headers'] ?? []) as $h) {
                    $name = strtolower($h['name'] ?? '');
                    $hdr[$name] = $h['value'] ?? '';
                }
                $from = $hdr['from'] ?? '';
                $fromName = $from;
                $fromEmail = $from;
                if (preg_match('/^(.*?)\s*<([^>]+)>\s*$/', $from, $m)) {
                    $fromName = trim($m[1], " \t\n\r\0\x0B\"'");
                    $fromEmail = trim($m[2]);
                    if ($fromName === '') {
                        $fromName = $fromEmail;
                    }
                }
                $dateIso = null;
                if (isset($hdr['date']) && ($ts = strtotime($hdr['date'])) !== false) {
                    $dateIso = (new \DateTimeImmutable('@' . $ts))->setTimezone(new \DateTimeZone('Europe/Paris'))->format(\DATE_ATOM);
                }
                $allMessages[] = [
                    'id' => $id,
                    'threadId' => $threadId,
                    'fromName' => $fromName,
                    'fromEmail' => $fromEmail,
                    'subject' => $hdr['subject'] ?? '(sans objet)',
                    'snippet' => $json['snippet'] ?? '',
                    'dateIso' => $dateIso,
                    'account' => $email,
                    'url' => "https://mail.google.com/mail/u/0/#inbox/{$threadId}",
                ];
            }
        }

        // Trier par date décroissante
        usort($allMessages, static function (array $a, array $b): int {
            return strcmp((string) ($b['dateIso'] ?? ''), (string) ($a['dateIso'] ?? ''));
        });

        return [
            'connected' => true,
            'unreadShown' => count($allMessages),
            'messages' => $allMessages,
            'accounts' => array_map(static fn (array $a): string => $a['email'], $connectedAccounts),
        ];
    }
}
