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
 * - id : retire les DEFAULT nextval() hérités. Doctrine utilise la stratégie SEQUENCE
 *   et appelle nextval() lui-même ; les séquences sont conservées.
 */
final class Version20261215101000 extends AbstractMigration
{
    private const ID_TABLES = [
        'divercity.space_highlight', 'divercity.highlighted_resource', 'divercity.notification',
        'divercity.space_statistic', 'divercity.status', 'divercity.blocked_period',
        'divercity.booking_attachment', 'divercity.event_activity_type', 'divercity.information_source',
        'geo_data', 'media_object', 'project_resource', 'admin3_boundary', 'highlighted_item',
        'qgis_map', '"user"', 'user_like', 'user_password_token', 'admin1_boundary', 'page_view',
        'refresh_tokens', 'connection_log', 'atlas', 'app_content_comment', 'qgis_project',
    ];

    private const BANOC_INDEXES = [
        'actor' => 'UNIQ_447556F9EC3D194B',
        'project' => 'UNIQ_2FB3D0EEEC3D194B',
        'resource' => 'UNIQ_BC91F416EC3D194B',
    ];

    public function getDescription(): string
    {
        return 'Rattrapage : index uniques banoc_url, administrative_scopes NOT NULL, ancien index slug, DEFAULT des id';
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

        foreach (self::ID_TABLES as $table) {
            $this->addSql(sprintf('ALTER TABLE %s ALTER id DROP DEFAULT', $table));
        }
    }

    public function down(Schema $schema): void
    {
        // Rattrapage de données : rien à défaire de façon fiable.
    }
}
