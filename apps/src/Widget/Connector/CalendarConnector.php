<?php
namespace App\Widget\Connector;

use App\Google\GoogleAuthException;
use App\Google\GoogleTokenProvider;
use Symfony\Contracts\HttpClient\HttpClientInterface;

class CalendarConnector implements \App\Widget\WidgetConnectorInterface
{
    private const TZ = 'Europe/Paris';
    private const NAGER_URL = 'https://date.nager.at/api/v3/PublicHolidays/%d/FR';

    public function __construct(private GoogleTokenProvider $google, private HttpClientInterface $httpClient, private string $holidaysCacheFile) {}

    public static function widgetId(): string { return 'calendar'; }

    public function fetch(): array
    {
        $tz = new \DateTimeZone(self::TZ);
        $today = (new \DateTimeImmutable('now', $tz))->format('Y-m-d');
        $days = $this->loadHolidays($today);
        $holidaysToday = array_values(array_filter($days, fn($d) => ($d['date'] ?? '') === $today));
        $future = array_values(array_filter($days, fn($d) => ($d['date'] ?? '') > $today));
        usort($future, fn($a, $b) => strcmp($a['date'], $b['date']));
        $nextHoliday = null;
        if ($future !== []) {
            $d = $future[0]['date'];
            $diff = (new \DateTimeImmutable($today, $tz))->diff(new \DateTimeImmutable($d, $tz));
            $nextHoliday = ['localName' => $future[0]['localName'], 'date' => $d, 'daysUntil' => (int) $diff->days];
        }

        $googleConnected = false;
        $events = [];
        $partialError = null;
        if ($this->google->isConnected()) {
            $calendars = $this->google->listCalendars();
            if ($calendars === []) {
                foreach ($this->google->getAccounts() as $acc) {
                    if (($acc['connected'] ?? false) && !empty($acc['refreshToken'])) {
                        $calendars[] = ['id' => 'primary', 'summary' => 'Principal', 'primary' => true, 'backgroundColor' => null, 'account' => (string) ($acc['email'] ?? '')];
                    }
                }
            }
            foreach ($calendars as $cal) {
                $calId = (string) ($cal['id'] ?? '');
                $email = (string) ($cal['account'] ?? '');
                if ($calId === '' || $email === '') {
                    continue;
                }
                try {
                    $timeMin = (new \DateTimeImmutable('today 00:00:00', $tz))->format(\DATE_ATOM);
                    $timeMax = (new \DateTimeImmutable('today 23:59:59', $tz))->format(\DATE_ATOM);
                    $res = $this->google->authenticatedGetForAccount($email, 'https://www.googleapis.com/calendar/v3/calendars/' . rawurlencode($calId) . '/events', [
                        'timeMin' => $timeMin,
                        'timeMax' => $timeMax,
                        'singleEvents' => 'true',
                        'orderBy' => 'startTime',
                        'maxResults' => 30,
                        'timeZone' => self::TZ,
                    ]);
                    foreach (($res['items'] ?? []) as $ev) {
                    $start = $ev['start'] ?? [];
                    $end = $ev['end'] ?? [];
                    $allDay = isset($start['date']);
                    if ($allDay) {
                        $startIso = (new \DateTimeImmutable($start['date'], $tz))->format(\DATE_ATOM);
                        $endIso = isset($end['date']) ? (new \DateTimeImmutable($end['date'], $tz))->format(\DATE_ATOM) : null;
                    } else {
                        $startIso = (new \DateTimeImmutable($start['dateTime']))->format(\DATE_ATOM);
                        $endIso = isset($end['dateTime']) ? (new \DateTimeImmutable($end['dateTime']))->format(\DATE_ATOM) : null;
                    }
                    $desc = $ev['description'] ?? null;
                    if ($desc !== null) {
                        $desc = trim(mb_substr(strip_tags(html_entity_decode($desc)), 0, 200));
                        if ($desc === '') {
                            $desc = null;
                        }
                    }
                    $meetLink = null;
                    if (isset($ev['conferenceData']['entryPoints'])) {
                        foreach ($ev['conferenceData']['entryPoints'] as $ep) {
                            if (($ep['entryPointType'] ?? '') === 'video') {
                                $meetLink = $ep['uri'] ?? null;
                                break;
                            }
                        }
                    }
                    if ($meetLink === null) {
                        $meetLink = $ev['hangoutLink'] ?? null;
                    }
                    $events[] = [
                        'account' => $email,
                        'id' => $ev['id'] ?? null,
                        'summary' => $ev['summary'] ?? '(sans titre)',
                        'startIso' => $startIso,
                        'endIso' => $endIso,
                        'allDay' => $allDay,
                        'location' => $ev['location'] ?? null,
                        'description' => $desc,
                        'htmlLink' => $ev['htmlLink'] ?? null,
                        'meetLink' => $meetLink,
                        'calendar' => (string) ($cal['summary'] ?? $calId),
                        'calendarId' => $calId,
                    ];
                }
                $googleConnected = true;
            } catch (GoogleAuthException $e) {
                $partialError = $e->getMessage();
            } catch (\Throwable $e) {
                $partialError = $e->getMessage();
            }
            }
        }

        $result = [
            'googleConnected' => $googleConnected,
            'timezone' => self::TZ,
            'holidaysToday' => $holidaysToday,
            'nextHoliday' => $nextHoliday,
            'events' => $events,
        ];
        if ($partialError !== null) {
            $result['_partialError'] = $partialError;
        }
        return $result;
    }

    private function loadHolidays(string $today): array
    {
        $cache = $this->readCache();
        $now = time();
        if ($cache !== null && isset($cache['fetchedAt']) && ($now - (int)$cache['fetchedAt']) < 7 * 86400) {
            return $this->flattenYears($cache['years'] ?? []);
        }
        $year = (int) substr($today, 0, 4);
        $yearsToFetch = [$year];
        if (substr($today, 5, 2) === '12') {
            $yearsToFetch[] = $year + 1;
        }
        $merged = $cache['years'] ?? [];
        $ok = false;
        foreach ($yearsToFetch as $y) {
            try {
                $response = $this->httpClient->request('GET', sprintf(self::NAGER_URL, $y));
                if ($response->getStatusCode() !== 200) {
                    continue;
                }
                $json = $response->toArray(false);
                $merged[(string)$y] = array_map(fn($d) => ['date' => $d['date'], 'localName' => $d['localName']], $json);
                $ok = true;
            } catch (\Throwable) {
                // keep old
            }
        }
        if ($ok) {
            $cache = ['years' => $merged, 'fetchedAt' => $now];
            @file_put_contents($this->holidaysCacheFile, json_encode($cache));
        } elseif ($cache !== null) {
            return $this->flattenYears($cache['years'] ?? []);
        }
        if (!isset($cache['years'])) {
            return [];
        }
        return $this->flattenYears($cache['years']);
    }

    private function readCache(): ?array
    {
        if (!is_file($this->holidaysCacheFile)) {
            return null;
        }
        $raw = @file_get_contents($this->holidaysCacheFile);
        if ($raw === false) {
            return null;
        }
        $data = json_decode($raw, true);
        return is_array($data) ? $data : null;
    }

    private function flattenYears(array $years): array
    {
        $out = [];
        foreach ($years as $list) {
            if (is_array($list)) {
                foreach ($list as $d) {
                    if (isset($d['date'], $d['localName'])) {
                        $out[] = ['date' => $d['date'], 'localName' => $d['localName']];
                    }
                }
            }
        }
        return $out;
    }
}
