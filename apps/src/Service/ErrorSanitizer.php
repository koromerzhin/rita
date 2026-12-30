<?php

declare(strict_types=1);

namespace App\Service;

final class ErrorSanitizer
{
    public function sanitize(string $message): string
    {
        // Masque les en-têtes Bearer
        $message = preg_replace('/Bearer\s+[^\s,;"\']+/i', 'Bearer [masqué]', $message) ?? $message;

        // Réduit les URLs au schéma + hôte + chemin sans query string ni fragment
        $message = preg_replace_callback('~https?://\S+~i', static fn (array $m): string => preg_replace('/[?#].*$/', '', $m[0]) ?? '', $message) ?? $message;

        // Masque les paramètres sensibles hors URL (api_key=..., access_token=..., token=...)
        $message = preg_replace('/\b(api_key|access_token|token|password|key)=[^\s&]+/i', '[paramètre masqué]', $message) ?? $message;
        $message = str_replace('?', '', $message);

        $message = preg_replace('/\s+/', ' ', trim($message)) ?? trim($message);

        return mb_substr($message, 0, 300);
    }
}
