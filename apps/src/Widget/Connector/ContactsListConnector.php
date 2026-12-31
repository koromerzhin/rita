<?php
namespace App\Widget\Connector;

use App\Google\GoogleTokenProvider;

class ContactsListConnector implements \App\Widget\WidgetConnectorInterface
{
    public function __construct(private GoogleTokenProvider $google) {}

    public static function widgetId(): string { return 'contacts_list'; }

    public function fetch(): array
    {
        $contacts = $this->google->listContacts();
        $items = [];
        foreach ($contacts as $c) {
            $items[] = [
                'name' => $c['name'],
                'photo' => $c['photo'],
                'emails' => $c['emails'] ?? [],
                'phones' => $c['phones'] ?? [],
                'organization' => $c['organization'] ?? null,
                'account' => $c['account'],
                'birthdays' => $c['birthdays'] ?? [],
            ];
        }
        usort($items, static fn (array $a, array $b): int => strcmp($a['name'], $b['name']));
        return [
            'connected' => $this->google->isConnected(),
            'count' => count($items),
            'contacts' => $items,
            'accounts' => array_map(static fn (array $a): string => $a['email'], $this->google->getAccounts()),
        ];
    }
}
