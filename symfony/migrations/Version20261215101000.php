<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Migration de rattrapage : remet en phase les bases existantes (locales, UAT, prod)
 * avec le mapping Doctrine. Sans effet sur une base créée uniquement par les migrations.
 *
 * - banoc_url : les chaînes vides deviennent NULL, puis les index uniques sont créés
 *   (Version20260807090635 les avait sautés à cause de ces doublons "").
 * - administrative_scopes (actor, project) : les lignes vides reçoivent 'national' (même règle que
 *   Version20250407142831 pour les projets), puis la colonne passe NOT NULL.
 * - idx_project_slug : ancien index remplacé par idx_project_slug_is_validated.
 * - id : on NE touche PAS aux DEFAULT nextval() des colonnes id. Doctrine (stratégie SEQUENCE)
 *   n'en a pas besoin, mais la prod les garde comme filet de sécurité pour les insertions SQL
 *   directes (scripts/check-sequences-puc-prod.sh --fix les remet à chaque déploiement).
 *   doctrine:schema:validate signalera donc des « ALTER id DROP DEFAULT » : écart attendu, à ignorer.
 */
final class Version20261215101000 extends AbstractMigration
{
    private const BANOC_INDEXES = [
        'actor' => 'UNIQ_447556F9EC3D194B',
        'project' => 'UNIQ_2FB3D0EEEC3D194B',
        'resource' => 'UNIQ_BC91F416EC3D194B',
    ];

    public function getDescription(): string
    {
        return 'Rattrapage : index uniques banoc_url, administrative_scopes NOT NULL, ancien index slug';
    }

    public function up(Schema $schema): void
    {
        foreach (self::BANOC_INDEXES as $table => $index) {
            $this->addSql(sprintf("UPDATE %s SET banoc_url = NULL WHERE TRIM(banoc_url) = ''", $table));
            $this->addSql(sprintf('CREATE UNIQUE INDEX IF NOT EXISTS %s ON %s (banoc_url)', $index, $table));
        }

        foreach (['actor', 'project'] as $table) {
            $this->addSql(sprintf("UPDATE %s SET administrative_scopes = 'national' WHERE administrative_scopes IS NULL OR administrative_scopes = ''", $table));
            $this->addSql(sprintf('ALTER TABLE %s ALTER administrative_scopes SET NOT NULL', $table));
        }

        $this->addSql('DROP INDEX IF EXISTS idx_project_slug');
    }

    public function down(Schema $schema): void
    {
        // Rattrapage de données : rien à défaire de façon fiable.
    }
}
