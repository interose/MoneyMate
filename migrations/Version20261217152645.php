<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261217152645 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Asset: country and sector of stocks';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE asset ADD country VARCHAR(2) DEFAULT NULL, ADD sector VARCHAR(64) DEFAULT NULL, ADD profile_checked_at DATETIME DEFAULT NULL COMMENT \'(DC2Type:datetime_immutable)\'');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE asset DROP country, DROP sector, DROP profile_checked_at');
    }
}
