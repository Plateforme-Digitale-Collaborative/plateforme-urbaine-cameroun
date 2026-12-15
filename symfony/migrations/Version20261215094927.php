<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Supprime idx_booking_attachment_media_object, doublon de l'index de clé étrangère
 * généré par Doctrine sur booking_attachment(file_object_id).
 * Les autres index recréés en boucle par les migrations précédentes sont désormais
 * déclarés dans les entités (BookingAttachment, Resource, ActorAssignment).
 */
final class Version20261215094927 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Supprime l\'index en doublon divercity.idx_booking_attachment_media_object';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('DROP INDEX IF EXISTS divercity.idx_booking_attachment_media_object');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('CREATE INDEX IF NOT EXISTS idx_booking_attachment_media_object ON divercity.booking_attachment (file_object_id)');
    }
}
