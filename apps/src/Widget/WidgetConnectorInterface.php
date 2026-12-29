<?php

declare(strict_types=1);

namespace App\Widget;

interface WidgetConnectorInterface
{
    public static function widgetId(): string;

    /**
     * Retourne le payload du widget.
     * Convention : la clé réservée '_partialError' => string signale un résultat partiel (status='partial') ;
     * elle est retirée du payload avant stockage.
     */
    public function fetch(): array;
}
