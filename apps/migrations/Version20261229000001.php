<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use App\Persistence\SchemaFactory;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261229000001 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Tables settings et widget_cache pour Rita';
    }

    public function up(Schema $schema): void
    {
        SchemaFactory::createSchema($schema);
    }

    public function down(Schema $schema): void
    {
        if ($schema->hasTable('settings')) {
            $schema->dropTable('settings');
        }
        if ($schema->hasTable('widget_cache')) {
            $schema->dropTable('widget_cache');
        }
    }
}
