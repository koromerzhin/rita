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
        if (!$this->google->isConnected()) {
            return ['connected' => false, 'unreadShown' => 0, 'messages' => []];
        }
        $token = $this->google->getValidAccessToken();
        $list = $this->google->authenticatedGet('https://gmail.googleapis.com/gmail/v1/users/me/messages', [
            'q' => 'in:inbox is:unread',
            'maxResults' => 15,
        ]);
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
        $items = [];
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
            $items[] = [
                'id' => $id,
                'threadId' => $threadId,
                'fromName' => $fromName,
                'fromEmail' => $fromEmail,
                'subject' => $hdr['subject'] ?? '(sans objet)',
                'snippet' => $json['snippet'] ?? '',
                'dateIso' => $dateIso,
                'url' => "https://mail.google.com/mail/u/0/#inbox/{$threadId}",
            ];
        }
        return ['connected' => true, 'unreadShown' => count($items), 'messages' => $items];
    }
}
