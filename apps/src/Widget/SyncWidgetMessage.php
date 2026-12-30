<?php

declare(strict_types=1);

namespace App\Widget;

final class SyncWidgetMessage
{
    public function __construct(public readonly string $widgetId)
    {
    }
}
