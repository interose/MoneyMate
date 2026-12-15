<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Renames instead of the generated DROP/CREATE, so the rows stay. The foreign keys keep their old names.
 */
final class Version20261215091145 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Depot: rename security* to asset*';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('RENAME TABLE security TO asset, security_transaction TO asset_transaction, security_price TO asset_price');
        $this->addSql('ALTER TABLE asset_transaction CHANGE security_id asset_id INT NOT NULL');
        $this->addSql('ALTER TABLE asset_price CHANGE security_id asset_id INT NOT NULL');
        $this->addSql('ALTER TABLE holding_snapshot CHANGE security_id asset_id INT NOT NULL');
        $this->addSql('ALTER TABLE asset RENAME INDEX uniq_security_isin TO uniq_asset_isin');
        $this->addSql('ALTER TABLE asset_transaction RENAME INDEX idx_security_transaction_date TO idx_asset_transaction_date');
        $this->addSql('ALTER TABLE asset_transaction RENAME INDEX IDX_529852B08510D4DE TO IDX_F94F5CD88510D4DE');
        $this->addSql('ALTER TABLE asset_transaction RENAME INDEX IDX_529852B06DBE4214 TO IDX_F94F5CD85DA1941');
        $this->addSql('ALTER TABLE asset_transaction RENAME INDEX UNIQ_529852B02FC0CB0F TO UNIQ_F94F5CD82FC0CB0F');
        $this->addSql('ALTER TABLE asset_price RENAME INDEX uniq_security_price_day TO uniq_asset_price_day');
        $this->addSql('ALTER TABLE asset_price RENAME INDEX IDX_2674C1736DBE4214 TO IDX_5F930C9E5DA1941');
        $this->addSql('ALTER TABLE holding_snapshot RENAME INDEX IDX_B8DBC17A6DBE4214 TO IDX_B8DBC17A5DA1941');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE holding_snapshot RENAME INDEX IDX_B8DBC17A5DA1941 TO IDX_B8DBC17A6DBE4214');
        $this->addSql('ALTER TABLE asset_price RENAME INDEX IDX_5F930C9E5DA1941 TO IDX_2674C1736DBE4214');
        $this->addSql('ALTER TABLE asset_price RENAME INDEX uniq_asset_price_day TO uniq_security_price_day');
        $this->addSql('ALTER TABLE asset_transaction RENAME INDEX UNIQ_F94F5CD82FC0CB0F TO UNIQ_529852B02FC0CB0F');
        $this->addSql('ALTER TABLE asset_transaction RENAME INDEX IDX_F94F5CD85DA1941 TO IDX_529852B06DBE4214');
        $this->addSql('ALTER TABLE asset_transaction RENAME INDEX IDX_F94F5CD88510D4DE TO IDX_529852B08510D4DE');
        $this->addSql('ALTER TABLE asset_transaction RENAME INDEX idx_asset_transaction_date TO idx_security_transaction_date');
        $this->addSql('ALTER TABLE asset RENAME INDEX uniq_asset_isin TO uniq_security_isin');
        $this->addSql('ALTER TABLE holding_snapshot CHANGE asset_id security_id INT NOT NULL');
        $this->addSql('ALTER TABLE asset_price CHANGE asset_id security_id INT NOT NULL');
        $this->addSql('ALTER TABLE asset_transaction CHANGE asset_id security_id INT NOT NULL');
        $this->addSql('RENAME TABLE asset TO security, asset_transaction TO security_transaction, asset_price TO security_price');
    }
}
