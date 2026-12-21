<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Auto-generated Migration: Please modify to your needs!
 */
final class Version20261221121109 extends AbstractMigration
{
    public function getDescription(): string
    {
        return '';
    }

    public function up(Schema $schema): void
    {
        // this up() migration is auto-generated, please modify it to your needs
        $this->addSql('ALTER TABLE account CHANGE created_at created_at DATETIME DEFAULT NULL, CHANGE last_fetched_at last_fetched_at DATETIME DEFAULT NULL');
        $this->addSql('ALTER TABLE asset CHANGE ticker_checked_at ticker_checked_at DATETIME DEFAULT NULL, CHANGE profile_checked_at profile_checked_at DATETIME DEFAULT NULL');
        $this->addSql('ALTER TABLE asset_price CHANGE price_date price_date DATE NOT NULL');
        $this->addSql('ALTER TABLE asset_transaction CHANGE transaction_date transaction_date DATE NOT NULL');
        $this->addSql('ALTER TABLE holding_snapshot CHANGE snapshot_date snapshot_date DATE NOT NULL, CHANGE fetched_at fetched_at DATETIME NOT NULL');
    }

    public function down(Schema $schema): void
    {
        // this down() migration is auto-generated, please modify it to your needs
        $this->addSql('ALTER TABLE account CHANGE created_at created_at DATETIME DEFAULT NULL COMMENT \'(DC2Type:datetime_immutable)\', CHANGE last_fetched_at last_fetched_at DATETIME DEFAULT NULL COMMENT \'(DC2Type:datetime_immutable)\'');
        $this->addSql('ALTER TABLE asset CHANGE ticker_checked_at ticker_checked_at DATETIME DEFAULT NULL COMMENT \'(DC2Type:datetime_immutable)\', CHANGE profile_checked_at profile_checked_at DATETIME DEFAULT NULL COMMENT \'(DC2Type:datetime_immutable)\'');
        $this->addSql('ALTER TABLE asset_price CHANGE price_date price_date DATE NOT NULL COMMENT \'(DC2Type:date_immutable)\'');
        $this->addSql('ALTER TABLE asset_transaction CHANGE transaction_date transaction_date DATE NOT NULL COMMENT \'(DC2Type:date_immutable)\'');
        $this->addSql('ALTER TABLE holding_snapshot CHANGE snapshot_date snapshot_date DATE NOT NULL COMMENT \'(DC2Type:date_immutable)\', CHANGE fetched_at fetched_at DATETIME NOT NULL COMMENT \'(DC2Type:datetime_immutable)\'');
    }
}
