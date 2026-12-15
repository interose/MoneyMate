<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Auto-generated Migration: Please modify to your needs!
 */
final class Version20261214135104 extends AbstractMigration
{
    public function getDescription(): string
    {
        return '';
    }

    public function up(Schema $schema): void
    {
        // this up() migration is auto-generated, please modify it to your needs
        $this->addSql('CREATE TABLE security_price (id INT AUTO_INCREMENT NOT NULL, security_id INT NOT NULL, price_date DATE NOT NULL COMMENT \'(DC2Type:date_immutable)\', close NUMERIC(18, 4) NOT NULL, INDEX IDX_2674C1736DBE4214 (security_id), UNIQUE INDEX uniq_security_price_day (security_id, price_date), PRIMARY KEY(id)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci` ENGINE = InnoDB');
        $this->addSql('ALTER TABLE security_price ADD CONSTRAINT FK_2674C1736DBE4214 FOREIGN KEY (security_id) REFERENCES security (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE security ADD ticker VARCHAR(24) DEFAULT NULL, ADD price_currency VARCHAR(3) DEFAULT NULL, ADD ticker_checked_at DATETIME DEFAULT NULL COMMENT \'(DC2Type:datetime_immutable)\'');
    }

    public function down(Schema $schema): void
    {
        // this down() migration is auto-generated, please modify it to your needs
        $this->addSql('ALTER TABLE security_price DROP FOREIGN KEY FK_2674C1736DBE4214');
        $this->addSql('DROP TABLE security_price');
        $this->addSql('ALTER TABLE security DROP ticker, DROP price_currency, DROP ticker_checked_at');
    }
}
