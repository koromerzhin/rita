<?php
namespace App\Controller;

use App\Google\GoogleTokenProvider;
use App\Settings\SettingsService;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Contracts\HttpClient\HttpClientInterface;

#[Route('/api/calendar')]
class CalendarController
{
    public function __construct(
        private SettingsService $settings,
        private GoogleTokenProvider $google,
        private HttpClientInterface $httpClient,
    ) {}

    #[Route('/events', name: 'api_calendar_events', methods: ['GET'])]
    public function events(Request $request): JsonResponse
    {
        $start = (string) $request->query->get('start', '');
        $end = (string) $request->query->get('end', '');
        if ($start === '' || $end === '') {
            return new JsonResponse(['error' => 'start et end requis.'], 400);
        }

        $cfg = $this->settings->getConfig();
        $country = (string) ($cfg['calendarCountry'] ?? 'FR');
        if (!preg_match('/^[A-Z]{2}$/', $country)) {
            $country = 'FR';
        }

        $events = [];

        // Jours fériés (Nager.Date) pour les années couvertes.
        try {
            $startDt = new \DateTimeImmutable($start);
            $endDt = new \DateTimeImmutable($end);
            $years = [];
            $y = (int) $startDt->format('Y');
            $ye = (int) $endDt->format('Y');
            for ($i = $y; $i <= $ye; $i++) {
                $years[] = $i;
            }
            foreach ($years as $year) {
                foreach ($this->loadHolidays($country, $year) as $h) {
                    $date = $h['date'] ?? null;
                    if (!is_string($date)) {
                        continue;
                    }
                    if ($date < $startDt->format('Y-m-d') || $date > $endDt->format('Y-m-d')) {
                        continue;
                    }
                    $events[] = [
                        'id' => 'holiday-' . $country . '-' . $date,
                        'title' => (string) ($h['localName'] ?? 'Jour férié'),
                        'start' => $date,
                        'allDay' => true,
                        'color' => '#b45309',
                        'textColor' => '#fff',
                    ];
                }
            }
        } catch (\Throwable) {
            // ignore
        }

        $googleConnected = $this->google->isConnected();
        if ($googleConnected) {
            try {
                $rawItems = $this->google->listCalendarEvents(null, $start, $end);
                $items = $rawItems;
                foreach ($items as $ev) {
                    $s = $ev['start'] ?? [];
                    $e = $ev['end'] ?? [];
                    $allDay = isset($s['date']);
                    if ($allDay) {
                        $startIso = $s['date'];
                        $endIso = $e['date'] ?? null;
                    } else {
                        $startIso = $s['dateTime'] ?? null;
                        $endIso = $e['dateTime'] ?? null;
                    }
                    if (!is_string($startIso)) {
                        continue;
                    }
                    $entry = [
                        'id' => (string) ($ev['id'] ?? uniqid('ev-', true)),
                        'title' => (string) ($ev['summary'] ?? '(sans titre)'),
                        'start' => $startIso,
                        'allDay' => $allDay,
                        'calendar' => (string) ($ev['_calendar'] ?? ''),
                        'account' => (string) ($ev['_account'] ?? ''),
                    ];
                    if (isset($ev['_color'])) {
                        $entry['color'] = (string) $ev['_color'];
                    }
                    if (is_string($endIso)) {
                        $entry['end'] = $endIso;
                    }
                    if (isset($ev['htmlLink'])) {
                        $entry['url'] = (string) $ev['htmlLink'];
                    }
                    $events[] = $entry;
                }
            } catch (\Throwable) {
                $googleConnected = false;
            }
        }

        $payload = [
            'events' => $events,
            'googleConnected' => $googleConnected,
            'country' => $country,
        ];
        return new JsonResponse($payload);
    }

    private function loadHolidays(string $country, int $year): array
    {
        $cacheFile = sys_get_temp_dir() . '/rita_holidays_' . $country . '_' . $year . '.json';

        if (is_file($cacheFile)) {
            $raw = @file_get_contents($cacheFile);
            $decoded = is_string($raw) ? json_decode($raw, true) : null;
            if (is_array($decoded) && isset($decoded['fetchedAt']) && (time() - (int) $decoded['fetchedAt']) < 7 * 86400) {
                return is_array($decoded['data'] ?? null) ? $decoded['data'] : [];
            }
        }

        try {
            $response = $this->httpClient->request('GET', sprintf('https://date.nager.at/api/v3/PublicHolidays/%d/%s', $year, $country));
            if ($response->getStatusCode() !== 200) {
                return [];
            }
            $json = $response->toArray(false);
            $data = array_map(fn ($d) => ['date' => $d['date'] ?? null, 'localName' => $d['localName'] ?? ($d['name'] ?? 'Jour férié')], $json);
            @mkdir(dirname($cacheFile), 0777, true);
            @file_put_contents($cacheFile, json_encode(['fetchedAt' => time(), 'data' => $data]));
            return $data;
        } catch (\Throwable) {
            return [];
        }
    }
}
