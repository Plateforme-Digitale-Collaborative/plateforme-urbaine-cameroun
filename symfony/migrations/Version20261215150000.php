<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * DiverCity : workflow de validation des réservations.
 *
 *   - space : adresses de la Coordo, de l'Office Manager et de la Direction
 *   - booking : suivi des étapes (transmission à la Direction, décision de la
 *     Direction en attente de notification, dernières relances)
 *   - les demandes déjà « En cours de traitement » sont considérées comme
 *     transmises à la Direction à la date de leur dernière mise à jour connue
 */
final class Version20261215150000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'DiverCity : workflow de validation des réservations (adresses de l\'espace, suivi des étapes, relances).';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE divercity.space ADD coordinator_email VARCHAR(180) DEFAULT NULL');
        $this->addSql('ALTER TABLE divercity.space ADD office_manager_email VARCHAR(180) DEFAULT NULL');
        $this->addSql('ALTER TABLE divercity.space ADD direction_email VARCHAR(180) DEFAULT NULL');

        $this->addSql('ALTER TABLE divercity.booking ADD forwarded_by_id INT DEFAULT NULL');
        $this->addSql('ALTER TABLE divercity.booking ADD forwarded_at TIMESTAMP(0) WITHOUT TIME ZONE DEFAULT NULL');
        $this->addSql('ALTER TABLE divercity.booking ADD direction_decision VARCHAR(20) DEFAULT NULL');
        $this->addSql('ALTER TABLE divercity.booking ADD direction_decided_by_id INT DEFAULT NULL');
        $this->addSql('ALTER TABLE divercity.booking ADD direction_decided_at TIMESTAMP(0) WITHOUT TIME ZONE DEFAULT NULL');
        $this->addSql('ALTER TABLE divercity.booking ADD direction_refusal_reason TEXT DEFAULT NULL');
        $this->addSql('ALTER TABLE divercity.booking ADD office_reminder_sent_at TIMESTAMP(0) WITHOUT TIME ZONE DEFAULT NULL');
        $this->addSql('ALTER TABLE divercity.booking ADD direction_reminder_sent_at TIMESTAMP(0) WITHOUT TIME ZONE DEFAULT NULL');
        $this->addSql('ALTER TABLE divercity.booking ADD notify_reminder_sent_at TIMESTAMP(0) WITHOUT TIME ZONE DEFAULT NULL');
        $this->addSql('ALTER TABLE divercity.booking ADD CONSTRAINT FK_9D23201DF3A26F7A FOREIGN KEY (forwarded_by_id) REFERENCES "user" (id) ON DELETE SET NULL NOT DEFERRABLE INITIALLY IMMEDIATE');
        $this->addSql('ALTER TABLE divercity.booking ADD CONSTRAINT FK_9D23201DCDC173A0 FOREIGN KEY (direction_decided_by_id) REFERENCES "user" (id) ON DELETE SET NULL NOT DEFERRABLE INITIALLY IMMEDIATE');
        $this->addSql('CREATE INDEX IDX_9D23201DF3A26F7A ON divercity.booking (forwarded_by_id)');
        $this->addSql('CREATE INDEX IDX_9D23201DCDC173A0 ON divercity.booking (direction_decided_by_id)');

        // Demandes déjà en cours de traitement : transmises à la Direction.
        $this->addSql(<<<'SQL'
            UPDATE divercity.booking b
            SET forwarded_at = COALESCE(b.processed_at, b.submitted_at)
            FROM divercity.status s
            WHERE s.id = b.status_id AND s.code = 'EN_COURS_DE_TRAITEMENT' AND b.forwarded_at IS NULL
        SQL);
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE divercity.booking DROP CONSTRAINT FK_9D23201DF3A26F7A');
        $this->addSql('ALTER TABLE divercity.booking DROP CONSTRAINT FK_9D23201DCDC173A0');
        $this->addSql('DROP INDEX divercity.IDX_9D23201DF3A26F7A');
        $this->addSql('DROP INDEX divercity.IDX_9D23201DCDC173A0');
        $this->addSql('ALTER TABLE divercity.booking DROP forwarded_by_id');
        $this->addSql('ALTER TABLE divercity.booking DROP forwarded_at');
        $this->addSql('ALTER TABLE divercity.booking DROP direction_decision');
        $this->addSql('ALTER TABLE divercity.booking DROP direction_decided_by_id');
        $this->addSql('ALTER TABLE divercity.booking DROP direction_decided_at');
        $this->addSql('ALTER TABLE divercity.booking DROP direction_refusal_reason');
        $this->addSql('ALTER TABLE divercity.booking DROP office_reminder_sent_at');
        $this->addSql('ALTER TABLE divercity.booking DROP direction_reminder_sent_at');
        $this->addSql('ALTER TABLE divercity.booking DROP notify_reminder_sent_at');
        $this->addSql('ALTER TABLE divercity.space DROP coordinator_email');
        $this->addSql('ALTER TABLE divercity.space DROP office_manager_email');
        $this->addSql('ALTER TABLE divercity.space DROP direction_email');
    }
}
