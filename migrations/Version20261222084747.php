<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261222084747 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Bank logos live in the data directory: account.logo_path holds only the file name (move the files from public/uploads/bank-logos to var/bank-logos)';
    }

    public function up(Schema $schema): void
    {
        $this->addSql("UPDATE account SET logo_path = substr(logo_path, 21) WHERE substr(logo_path, 1, 20) = '/uploads/bank-logos/'");
    }

    public function down(Schema $schema): void
    {
        $this->addSql("UPDATE account SET logo_path = '/uploads/bank-logos/' || logo_path WHERE logo_path IS NOT NULL");
    }
}
