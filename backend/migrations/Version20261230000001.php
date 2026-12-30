<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261230000001 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Phase 3 : immuabilité des écritures du grand livre (aucune modification ni suppression).';
    }

    public function up(Schema $schema): void
    {
        $this->addSql("CREATE OR REPLACE FUNCTION forbid_ledger_entries_mutation() RETURNS trigger AS $$
            BEGIN
                RAISE EXCEPTION 'Les écritures du grand livre sont immuables : correction par écriture inverse tracée.';
            END;
            $$ LANGUAGE plpgsql");
        $this->addSql('CREATE TRIGGER trg_ledger_entries_immutable BEFORE UPDATE OR DELETE ON ledger_entries FOR EACH ROW EXECUTE FUNCTION forbid_ledger_entries_mutation()');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP TRIGGER IF EXISTS trg_ledger_entries_immutable ON ledger_entries');
        $this->addSql('DROP FUNCTION IF EXISTS forbid_ledger_entries_mutation()');
    }
}
