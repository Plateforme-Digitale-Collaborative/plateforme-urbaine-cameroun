<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Réservations DiverCity sur plusieurs jours.
 *
 *   - nouvelle table divercity.booking_slot : un créneau (date + horaires) par jour réservé
 *   - nouvelle colonne divercity.booking.end_date : dernier jour de la réservation
 *
 * Reprise des données : chaque réservation existante devient une réservation
 * d'un seul jour (un créneau = son ancienne date et ses anciens horaires,
 * end_date = date). Rien n'est supprimé : booking.date / start_time / end_time
 * restent remplis (résumé du premier jour).
 */
final class Version20261215120000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'DiverCity : réservations sur plusieurs jours (table booking_slot + booking.end_date), reprise des réservations existantes.';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE SEQUENCE divercity.booking_slot_id_seq INCREMENT BY 1 MINVALUE 1 START 1');
        $this->addSql('CREATE TABLE divercity.booking_slot (id INT NOT NULL, booking_id UUID NOT NULL, date DATE NOT NULL, start_time TIME(0) WITHOUT TIME ZONE NOT NULL, end_time TIME(0) WITHOUT TIME ZONE NOT NULL, PRIMARY KEY(id))');
        $this->addSql('CREATE INDEX IDX_378DA09F3301C60 ON divercity.booking_slot (booking_id)');
        $this->addSql('CREATE INDEX idx_booking_slot_date ON divercity.booking_slot (date)');
        $this->addSql("COMMENT ON COLUMN divercity.booking_slot.booking_id IS '(DC2Type:uuid)'");
        $this->addSql('ALTER TABLE divercity.booking_slot ADD CONSTRAINT FK_378DA09F3301C60 FOREIGN KEY (booking_id) REFERENCES divercity.booking (id) ON DELETE CASCADE NOT DEFERRABLE INITIALLY IMMEDIATE');

        // end_date : ajoutée nullable, remplie, puis rendue obligatoire.
        $this->addSql('ALTER TABLE divercity.booking ADD end_date DATE DEFAULT NULL');
        $this->addSql('UPDATE divercity.booking SET end_date = date');
        $this->addSql('ALTER TABLE divercity.booking ALTER end_date SET NOT NULL');

        // Reprise : un créneau par réservation existante.
        $this->addSql(<<<'SQL'
            INSERT INTO divercity.booking_slot (id, booking_id, date, start_time, end_time)
            SELECT nextval('divercity.booking_slot_id_seq'), b.id, b.date, b.start_time, b.end_time
            FROM divercity.booking b
            WHERE NOT EXISTS (SELECT 1 FROM divercity.booking_slot s WHERE s.booking_id = b.id)
        SQL);
    }

    public function down(Schema $schema): void
    {
        // Les réservations multi-jours sont ramenées à leur premier jour
        // (booking.date / start_time / end_time contiennent déjà ce résumé).
        $this->addSql('ALTER TABLE divercity.booking_slot DROP CONSTRAINT FK_378DA09F3301C60');
        $this->addSql('DROP TABLE divercity.booking_slot');
        $this->addSql('DROP SEQUENCE divercity.booking_slot_id_seq');
        $this->addSql('ALTER TABLE divercity.booking DROP end_date');
    }
}
