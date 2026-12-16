<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261216000001 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Add the missing avatar_profile.username column';
    }

    public function up(Schema $schema): void
    {
        // The column was in use before any migration created it, so existing databases may have had
        // it added by hand. Return instead of skipIf(), which would leave this migration pending forever.
        if ($schema->hasTable('avatar_profile') && $schema->getTable('avatar_profile')->hasColumn('username')) {
            $this->write('avatar_profile.username already exists, nothing to do.');

            return;
        }

        $this->addSql('ALTER TABLE avatar_profile ADD COLUMN username VARCHAR(255) DEFAULT NULL');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE avatar_profile DROP COLUMN username');
    }
}
