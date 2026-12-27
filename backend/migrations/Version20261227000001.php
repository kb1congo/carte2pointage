<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261227000001 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Immuabilité des versions de CGU au niveau PostgreSQL (D-041).';
    }

    public function up(Schema $schema): void
    {
        $this->addSql(<<<'SQL'
            CREATE FUNCTION forbid_terms_versions_mutation() RETURNS trigger AS $$
            BEGIN
                RAISE EXCEPTION 'Une version des CGU publiée est immuable.';
            END;
            $$ LANGUAGE plpgsql
            SQL);
        $this->addSql('CREATE TRIGGER trg_terms_versions_immutable BEFORE UPDATE OR DELETE ON terms_versions FOR EACH ROW EXECUTE FUNCTION forbid_terms_versions_mutation()');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP TRIGGER IF EXISTS trg_terms_versions_immutable ON terms_versions');
        $this->addSql('DROP FUNCTION IF EXISTS forbid_terms_versions_mutation()');
    }
}
