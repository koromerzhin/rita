<?php

declare(strict_types=1);

namespace App\Widget;

use Symfony\Component\DependencyInjection\Attribute\AutowireIterator;

final class WidgetRegistry
{
    /** @var array<string, WidgetConnectorInterface> */
    private array $connectors = [];

    /** @param iterable<WidgetConnectorInterface> $connectors */
    public function __construct(#[AutowireIterator('app.widget_connector')] iterable $connectors)
    {
        foreach ($connectors as $connector) {
            $this->connectors[$connector::widgetId()] = $connector;
        }
    }

    public function allIds(): array
    {
        return WidgetMetadata::ORDER;
    }

    public function has(string $id): bool
    {
        return isset($this->connectors[$id]);
    }

    public function title(string $id): string
    {
        return WidgetMetadata::TITLES[$id] ?? $id;
    }

    public function defaultInterval(string $id): int
    {
        if (!WidgetMetadata::isValidId($id)) {
            throw new \InvalidArgumentException("Widget inconnu : $id");
        }

        return WidgetMetadata::DEFAULT_INTERVALS[$id];
    }

    public function connector(string $id): WidgetConnectorInterface
    {
        if (!isset($this->connectors[$id])) {
            throw new \InvalidArgumentException("Connecteur inconnu : $id");
        }

        return $this->connectors[$id];
    }
}
