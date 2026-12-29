<?php

declare(strict_types=1);

namespace App\Widget;

use Psr\Log\LoggerInterface;
use Symfony\Component\Mercure\HubInterface;
use Symfony\Component\Mercure\Update;

final class WidgetPublisher
{
    public const TOPIC = 'https://rita.traefik.me/topics/widgets';

    public function __construct(
        private readonly HubInterface $hub,
        private readonly LoggerInterface $logger,
    ) {
    }

    public function publishUpdated(string $widgetId): void
    {
        try {
            $data = [
                'type' => 'widget.updated',
                'widget' => $widgetId,
                'syncedAt' => (new \DateTimeImmutable('now', new \DateTimeZone('Europe/Paris')))->format(DATE_ATOM),
            ];
            $this->hub->publish(new Update(
                self::TOPIC,
                json_encode($data, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE),
                false,
            ));
        } catch (\Throwable $e) {
            $this->logger->warning('Publication Mercure échouée (ignorée)', ['widget' => $widgetId, 'error' => $e->getMessage()]);
        }
    }
}
