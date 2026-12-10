<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Auto-generated Migration: Please modify to your needs!
 */
final class Version20261210124720 extends AbstractMigration
{
    public function getDescription(): string
    {
        return '';
    }

    public function up(Schema $schema): void
    {
        // this up() migration is auto-generated, please modify it to your needs
        $this->addSql('CREATE TABLE holding_snapshot (id INT AUTO_INCREMENT NOT NULL, sub_account_id INT NOT NULL, security_id INT NOT NULL, snapshot_date DATE NOT NULL COMMENT \'(DC2Type:date_immutable)\', quantity NUMERIC(18, 6) NOT NULL, price NUMERIC(18, 4) DEFAULT NULL, acquisition_price NUMERIC(18, 4) DEFAULT NULL, currency VARCHAR(3) DEFAULT NULL, value INT NOT NULL, fetched_at DATETIME NOT NULL COMMENT \'(DC2Type:datetime_immutable)\', INDEX IDX_B8DBC17AB7A0CC77 (sub_account_id), INDEX IDX_B8DBC17A6DBE4214 (security_id), INDEX idx_holding_date (snapshot_date), UNIQUE INDEX uniq_holding_day (sub_account_id, security_id, snapshot_date), PRIMARY KEY(id)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci` ENGINE = InnoDB');
        $this->addSql('CREATE TABLE security (id INT AUTO_INCREMENT NOT NULL, isin VARCHAR(12) NOT NULL, wkn VARCHAR(12) DEFAULT NULL, name VARCHAR(255) NOT NULL, type VARCHAR(8) NOT NULL, UNIQUE INDEX uniq_security_isin (isin), PRIMARY KEY(id)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci` ENGINE = InnoDB');
        $this->addSql('ALTER TABLE holding_snapshot ADD CONSTRAINT FK_B8DBC17AB7A0CC77 FOREIGN KEY (sub_account_id) REFERENCES sub_account (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE holding_snapshot ADD CONSTRAINT FK_B8DBC17A6DBE4214 FOREIGN KEY (security_id) REFERENCES security (id)');
    }

    public function down(Schema $schema): void
    {
        // this down() migration is auto-generated, please modify it to your needs
        $this->addSql('ALTER TABLE holding_snapshot DROP FOREIGN KEY FK_B8DBC17AB7A0CC77');
        $this->addSql('ALTER TABLE holding_snapshot DROP FOREIGN KEY FK_B8DBC17A6DBE4214');
        $this->addSql('DROP TABLE holding_snapshot');
        $this->addSql('DROP TABLE security');
    }
}
