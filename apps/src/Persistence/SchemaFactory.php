<?php

declare(strict_types=1);

namespace App\Persistence;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\DBAL\Types\Types;

final class SchemaFactory
{
    public static function createSchema(Schema $schema): void
    {
        if (!$schema->hasTable('settings')) {
            $settings = $schema->createTable('settings');
            $settings->addColumn('setting_key', Types::STRING, ['length' => 64]);
            $settings->addColumn('value', Types::TEXT);
            $settings->addColumn('updated_at', Types::DATETIME_IMMUTABLE);
            $settings->setPrimaryKey(['setting_key']);
        }

        if (!$schema->hasTable('widget_cache')) {
            $cache = $schema->createTable('widget_cache');
            $cache->addColumn('widget', Types::STRING, ['length' => 32]);
            $cache->addColumn('payload', Types::TEXT, ['notnull' => false]);
            $cache->addColumn('status', Types::STRING, ['length' => 16, 'default' => 'never_synced']);
            $cache->addColumn('error_message', Types::TEXT, ['notnull' => false]);
            $cache->addColumn('last_sync_at', Types::DATETIME_IMMUTABLE, ['notnull' => false]);
            $cache->addColumn('next_sync_at', Types::DATETIME_IMMUTABLE, ['notnull' => false]);
            $cache->addColumn('updated_at', Types::DATETIME_IMMUTABLE);
            $cache->setPrimaryKey(['widget']);
        }
    }

    public static function createTables(Connection $connection): void
    {
        $schema = new Schema();
        self::createSchema($schema);
        foreach ($schema->toSql($connection->getDatabasePlatform()) as $sql) {
            $connection->executeStatement($sql);
        }
    }
}
