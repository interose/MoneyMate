<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Auto-generated Migration: Please modify to your needs!
 */
final class Version20261210131724 extends AbstractMigration
{
    public function getDescription(): string
    {
        return '';
    }

    public function up(Schema $schema): void
    {
        // this up() migration is auto-generated, please modify it to your needs
        $this->addSql('CREATE TABLE security_transaction (id INT AUTO_INCREMENT NOT NULL, depot_id INT NOT NULL, security_id INT NOT NULL, transaction_id INT DEFAULT NULL, type VARCHAR(8) NOT NULL, transaction_date DATE NOT NULL COMMENT \'(DC2Type:date_immutable)\', quantity NUMERIC(18, 6) DEFAULT NULL, amount INT NOT NULL, INDEX IDX_529852B08510D4DE (depot_id), INDEX IDX_529852B06DBE4214 (security_id), UNIQUE INDEX UNIQ_529852B02FC0CB0F (transaction_id), INDEX idx_security_transaction_date (transaction_date), PRIMARY KEY(id)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci` ENGINE = InnoDB');
        $this->addSql('ALTER TABLE security_transaction ADD CONSTRAINT FK_529852B08510D4DE FOREIGN KEY (depot_id) REFERENCES sub_account (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE security_transaction ADD CONSTRAINT FK_529852B06DBE4214 FOREIGN KEY (security_id) REFERENCES security (id)');
        $this->addSql('ALTER TABLE security_transaction ADD CONSTRAINT FK_529852B02FC0CB0F FOREIGN KEY (transaction_id) REFERENCES transaction (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE sub_account ADD clearing_account_id INT DEFAULT NULL');
        $this->addSql('ALTER TABLE sub_account ADD CONSTRAINT FK_2EE0A504EAB9527 FOREIGN KEY (clearing_account_id) REFERENCES sub_account (id) ON DELETE SET NULL');
        $this->addSql('CREATE INDEX IDX_2EE0A504EAB9527 ON sub_account (clearing_account_id)');
    }

    public function down(Schema $schema): void
    {
        // this down() migration is auto-generated, please modify it to your needs
        $this->addSql('ALTER TABLE security_transaction DROP FOREIGN KEY FK_529852B08510D4DE');
        $this->addSql('ALTER TABLE security_transaction DROP FOREIGN KEY FK_529852B06DBE4214');
        $this->addSql('ALTER TABLE security_transaction DROP FOREIGN KEY FK_529852B02FC0CB0F');
        $this->addSql('DROP TABLE security_transaction');
        $this->addSql('ALTER TABLE sub_account DROP FOREIGN KEY FK_2EE0A504EAB9527');
        $this->addSql('DROP INDEX IDX_2EE0A504EAB9527 ON sub_account');
        $this->addSql('ALTER TABLE sub_account DROP clearing_account_id');
    }
}
