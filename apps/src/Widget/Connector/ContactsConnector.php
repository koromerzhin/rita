<?php
namespace App\Widget\Connector;

use App\Google\GoogleTokenProvider;

class ContactsConnector implements \App\Widget\WidgetConnectorInterface
{
    public function __construct(private GoogleTokenProvider $google) {}

    public static function widgetId(): string { return 'contacts'; }

    public function fetch(): array
    {
        $contacts = $this->google->listContacts();
        // Trier par prochain anniversaire
        $today = new \DateTimeImmutable('today', new \DateTimeZone('Europe/Paris'));
        $items = [];
        foreach ($contacts as $c) {
            foreach ($c['birthdays'] as $bd) {
                $month = $bd['month'];
                $day = $bd['day'];
                // Prochain anniversaire cette année ou l'an prochain
                $year = (int) $today->format('Y');
                $date = \DateTimeImmutable::createFromFormat('Y-m-d', sprintf('%04d-%02d-%02d', $year, $month, $day), new \DateTimeZone('Europe/Paris'));
                if ($date === false || $date < $today) {
                    $date = \DateTimeImmutable::createFromFormat('Y-m-d', sprintf('%04d-%02d-%02d', $year + 1, $month, $day), new \DateTimeZone('Europe/Paris'));
                }
                $age = null;
                if ($bd['year'] !== null) {
                    $birthYear = $bd['year'];
                    $age = (int) $today->format('Y') - $birthYear;
                    if ($date > $today) {
                        $age = (int) $today->format('Y') - $birthYear;
                    }
                }
                $items[] = [
                    'name' => $c['name'],
                    'photo' => $c['photo'],
                    'account' => $c['account'],
                    'month' => $month,
                    'day' => $day,
                    'year' => $bd['year'],
                    'age' => $age,
                    'nextDate' => $date ? $date->format('Y-m-d') : null,
                    'daysUntil' => $date ? (int) $today->diff($date)->days : null,
                ];
                break; // un seul anniversaire par contact
            }
        }
        usort($items, static fn (array $a, array $b): int => ($a['daysUntil'] ?? 999) <=> ($b['daysUntil'] ?? 999));
        return [
            'connected' => $this->google->isConnected(),
            'count' => count($items),
            'birthdays' => $items,
            'accounts' => array_map(static fn (array $a): string => $a['email'], $this->google->getAccounts()),
        ];
    }
}
