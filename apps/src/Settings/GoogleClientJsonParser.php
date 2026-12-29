<?php

declare(strict_types=1);

namespace App\Settings;

use InvalidArgumentException;

final class GoogleClientJsonParser
{
    public function parse(string $rawJson): array
    {
        $data = json_decode($rawJson, true);
        if (!is_array($data)) {
            throw new InvalidArgumentException('Fichier client_secret.json invalide ou incomplet');
        }
        $entry = $data['web'] ?? $data['installed'] ?? null;
        if (!is_array($entry)
            || !is_string($entry['client_id'] ?? null) || trim($entry['client_id']) === ''
            || !is_string($entry['client_secret'] ?? null) || trim($entry['client_secret']) === ''
        ) {
            throw new InvalidArgumentException('Fichier client_secret.json invalide ou incomplet');
        }
        return ['clientId' => trim($entry['client_id']), 'clientSecret' => trim($entry['client_secret'])];
    }
}
