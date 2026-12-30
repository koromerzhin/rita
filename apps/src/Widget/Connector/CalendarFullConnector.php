<?php
namespace App\Widget\Connector;

use App\Google\GoogleTokenProvider;

class CalendarFullConnector implements \App\Widget\WidgetConnectorInterface
{
    public function __construct(private GoogleTokenProvider $google) {}

    public static function widgetId(): string { return 'calendar_full'; }

    public function fetch(): array
    {
        return [
            'configured' => $this->google->isConnected(),
            'googleConnected' => $this->google->isConnected(),
        ];
    }
}