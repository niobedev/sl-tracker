<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261216000002 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Allow several notification channels per tracked avatar';
    }

    public function up(Schema $schema): void
    {
        $this->addSql(<<<SQL
            CREATE TABLE tracked_avatar_notification_channel (
                tracked_avatar_id INT NOT NULL,
                notification_channel_id INT NOT NULL,
                PRIMARY KEY(tracked_avatar_id, notification_channel_id),
                INDEX IDX_1832EFA1C04D3A6 (tracked_avatar_id),
                INDEX IDX_1832EFA89870488 (notification_channel_id),
                CONSTRAINT fk_tanc_avatar FOREIGN KEY (tracked_avatar_id)
                    REFERENCES tracked_avatar(id) ON DELETE CASCADE,
                CONSTRAINT fk_tanc_channel FOREIGN KEY (notification_channel_id)
                    REFERENCES notification_channel(id) ON DELETE CASCADE
            ) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci` ENGINE = InnoDB
        SQL);

        $this->addSql(<<<SQL
            INSERT INTO tracked_avatar_notification_channel (tracked_avatar_id, notification_channel_id)
            SELECT id, notification_channel_id FROM tracked_avatar WHERE notification_channel_id IS NOT NULL
        SQL);

        $this->addSql('ALTER TABLE tracked_avatar DROP FOREIGN KEY fk_tracked_avatar_channel');
        $this->addSql('ALTER TABLE tracked_avatar DROP COLUMN notification_channel_id');
    }

    public function down(Schema $schema): void
    {
        $this->addSql(<<<SQL
            ALTER TABLE tracked_avatar
            ADD COLUMN notification_channel_id INT DEFAULT NULL,
            ADD CONSTRAINT fk_tracked_avatar_channel FOREIGN KEY (notification_channel_id)
                REFERENCES notification_channel(id) ON DELETE SET NULL
        SQL);

        // The old column holds one channel, so avatars with several keep only the oldest.
        $this->addSql(<<<SQL
            UPDATE tracked_avatar SET notification_channel_id = (
                SELECT MIN(link.notification_channel_id)
                FROM tracked_avatar_notification_channel link
                WHERE link.tracked_avatar_id = tracked_avatar.id
            )
        SQL);

        $this->addSql('DROP TABLE tracked_avatar_notification_channel');
    }
}
