<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * DiverCity : réservations simplifiées (saisies par un administrateur de l'espace).
 *
 *   - booking.is_simplified (false pour toutes les réservations existantes)
 *   - booking.role et booking.phone deviennent facultatifs en base ; ils restent
 *     obligatoires pour une réservation complète (validation applicative)
 */
final class Version20261215130000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'DiverCity : réservation simplifiée (booking.is_simplified, role et phone facultatifs).';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE divercity.booking ADD is_simplified BOOLEAN DEFAULT false NOT NULL');
        $this->addSql('ALTER TABLE divercity.booking ALTER phone DROP NOT NULL');
        $this->addSql('ALTER TABLE divercity.booking ALTER role DROP NOT NULL');
    }

    public function down(Schema $schema): void
    {
        // Les réservations simplifiées sans rôle / contact reçoivent une valeur vide.
        $this->addSql("UPDATE divercity.booking SET role = '' WHERE role IS NULL");
        $this->addSql("UPDATE divercity.booking SET phone = '' WHERE phone IS NULL");
        $this->addSql('ALTER TABLE divercity.booking ALTER role SET NOT NULL');
        $this->addSql('ALTER TABLE divercity.booking ALTER phone SET NOT NULL');
        $this->addSql('ALTER TABLE divercity.booking DROP is_simplified');
    }
}
