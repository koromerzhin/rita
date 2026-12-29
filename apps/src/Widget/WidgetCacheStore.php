<?php

declare(strict_types=1);

namespace App\Widget;

use Doctrine\DBAL\Connection;

class WidgetCacheStore
{
    public function __construct(private readonly Connection $connection)
    {
    }

    public function find(string $widgetId): ?array
    {
        $row = $this->connection->fetchAssociative('SELECT * FROM widget_cache WHERE widget = ?', [$widgetId]);
        if ($row === false) {
            return null;
        }

        return $this->normalizeRow($row);
    }

    public function all(): array
    {
        $rows = $this->connection->fetchAllAssociative('SELECT * FROM widget_cache');
        $out = [];
        foreach ($rows as $row) {
            $out[(string) $row['widget']] = $this->normalizeRow($row);
        }

        return $out;
    }

    public function saveResult(string $widgetId, array $payload, string $status, ?string $errorMessage, string $nextSyncAtIso): void
    {
        $now = (new \DateTimeImmutable('now', new \DateTimeZone('UTC')))->format('Y-m-d H:i:s');
        $data = [
            'payload' => json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_PRESERVE_ZERO_FRACTION),
            'status' => $status,
            'error_message' => $errorMessage,
            'last_sync_at' => $now,
            'next_sync_at' => $this->toDbDateTime($nextSyncAtIso),
            'updated_at' => $now,
        ];
        $this->upsert($widgetId, $data, array_merge(['widget' => $widgetId], $data));
    }

    public function markError(string $widgetId, string $errorMessage, string $nextSyncAtIso): void
    {
        $now = (new \DateTimeImmutable('now', new \DateTimeZone('UTC')))->format('Y-m-d H:i:s');
        $exists = $this->connection->fetchOne('SELECT widget FROM widget_cache WHERE widget = ?', [$widgetId]) !== false;

        if ($exists) {
            $this->connection->update('widget_cache', [
                'status' => 'error',
                'error_message' => $errorMessage,
                'next_sync_at' => $this->toDbDateTime($nextSyncAtIso),
                'updated_at' => $now,
            ], ['widget' => $widgetId]);
        } else {
            $this->connection->insert('widget_cache', [
                'widget' => $widgetId,
                'payload' => null,
                'status' => 'error',
                'error_message' => $errorMessage,
                'last_sync_at' => null,
                'next_sync_at' => $this->toDbDateTime($nextSyncAtIso),
                'updated_at' => $now,
            ]);
        }
    }

    private function upsert(string $widgetId, array $update, array $insert): void
    {
        $exists = $this->connection->fetchOne('SELECT widget FROM widget_cache WHERE widget = ?', [$widgetId]) !== false;
        if ($exists) {
            $this->connection->update('widget_cache', $update, ['widget' => $widgetId]);
        } else {
            $this->connection->insert('widget_cache', $insert);
        }
    }

    private function normalizeRow(array $row): array
    {
        $payload = null;
        if (isset($row['payload']) && $row['payload'] !== null && $row['payload'] !== '') {
            $decoded = json_decode((string) $row['payload'], true);
            $payload = is_array($decoded) ? $decoded : null;
        }

        return [
            'widget' => (string) $row['widget'],
            'payload' => $payload,
            'status' => (string) $row['status'],
            'errorMessage' => $row['error_message'] !== null ? (string) $row['error_message'] : null,
            'lastSyncAt' => $this->fromDbDateTime($row['last_sync_at'] ?? null),
            'nextSyncAt' => $this->fromDbDateTime($row['next_sync_at'] ?? null),
        ];
    }

    private function toDbDateTime(string $iso): string
    {
        return (new \DateTimeImmutable($iso))->setTimezone(new \DateTimeZone('UTC'))->format('Y-m-d H:i:s');
    }

    private function fromDbDateTime(mixed $value): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }
        $raw = (string) $value;
        if (!str_contains($raw, 'T')) {
            $raw .= ' UTC';
        }

        return (new \DateTimeImmutable($raw))->format(DATE_ATOM);
    }
}
