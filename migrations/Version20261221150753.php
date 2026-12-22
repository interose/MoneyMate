<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Auto-generated Migration: Please modify to your needs!
 */
final class Version20261221150753 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Name columns sort in German order: collation NOCASE, which SqliteSetupMiddleware replaces with a German one';
    }

    /**
     * SQLite rebuilds a table to change a column, and DROP TABLE with foreign keys on deletes the rows
     * that point to it (ON DELETE CASCADE: holdings and depot bookings of a sub_account). Foreign keys
     * can only be switched off outside a transaction, so this migration runs its own one.
     */
    public function isTransactional(): bool
    {
        return false;
    }

    public function up(Schema $schema): void
    {
        $this->addSql('PRAGMA foreign_keys = OFF');
        $this->addSql('BEGIN');
        $this->addSql('CREATE TEMPORARY TABLE __temp__account AS SELECT id, name, bic, bank_code, url, tan_media_name, tan_mechanism, username, password, website, logo_path, created_at, last_fetched_at FROM account');
        $this->addSql('DROP TABLE account');
        $this->addSql('CREATE TABLE account (id INTEGER PRIMARY KEY AUTOINCREMENT NOT NULL, name VARCHAR(255) NOT NULL COLLATE "NOCASE", bic VARCHAR(255) NOT NULL, bank_code VARCHAR(255) NOT NULL, url VARCHAR(255) NOT NULL, tan_media_name VARCHAR(255) DEFAULT NULL, tan_mechanism VARCHAR(255) DEFAULT NULL, username VARCHAR(255) NOT NULL, password VARCHAR(255) NOT NULL, website VARCHAR(255) DEFAULT NULL, logo_path VARCHAR(255) DEFAULT NULL, created_at DATETIME DEFAULT NULL, last_fetched_at DATETIME DEFAULT NULL)');
        $this->addSql('INSERT INTO account (id, name, bic, bank_code, url, tan_media_name, tan_mechanism, username, password, website, logo_path, created_at, last_fetched_at) SELECT id, name, bic, bank_code, url, tan_media_name, tan_mechanism, username, password, website, logo_path, created_at, last_fetched_at FROM __temp__account');
        $this->addSql('DROP TABLE __temp__account');
        $this->addSql('CREATE TEMPORARY TABLE __temp__category AS SELECT id, name, tree_ignore, dashboard_ignore, savings, category_group_id FROM category');
        $this->addSql('DROP TABLE category');
        $this->addSql('CREATE TABLE category (id INTEGER PRIMARY KEY AUTOINCREMENT NOT NULL, name VARCHAR(255) NOT NULL COLLATE "NOCASE", tree_ignore BOOLEAN DEFAULT NULL, dashboard_ignore BOOLEAN DEFAULT NULL, savings BOOLEAN DEFAULT 0 NOT NULL, category_group_id INTEGER DEFAULT NULL, CONSTRAINT FK_64C19C1492E5D3C FOREIGN KEY (category_group_id) REFERENCES category_group (id) ON UPDATE NO ACTION ON DELETE NO ACTION NOT DEFERRABLE INITIALLY IMMEDIATE)');
        $this->addSql('INSERT INTO category (id, name, tree_ignore, dashboard_ignore, savings, category_group_id) SELECT id, name, tree_ignore, dashboard_ignore, savings, category_group_id FROM __temp__category');
        $this->addSql('DROP TABLE __temp__category');
        $this->addSql('CREATE INDEX IDX_64C19C1492E5D3C ON category (category_group_id)');
        $this->addSql('CREATE TEMPORARY TABLE __temp__category_assignment_rule AS SELECT id, name, rule, type, flags, transaction_field, priority, active, category_id FROM category_assignment_rule');
        $this->addSql('DROP TABLE category_assignment_rule');
        $this->addSql('CREATE TABLE category_assignment_rule (id INTEGER PRIMARY KEY AUTOINCREMENT NOT NULL, name VARCHAR(255) DEFAULT \'\' NOT NULL COLLATE "NOCASE", rule VARCHAR(255) NOT NULL, type INTEGER NOT NULL, flags VARCHAR(8) DEFAULT \'i\' NOT NULL, transaction_field INTEGER NOT NULL, priority INTEGER DEFAULT 3 NOT NULL, active BOOLEAN DEFAULT 1 NOT NULL, category_id INTEGER NOT NULL, CONSTRAINT FK_45573D0212469DE2 FOREIGN KEY (category_id) REFERENCES category (id) ON UPDATE NO ACTION ON DELETE NO ACTION NOT DEFERRABLE INITIALLY IMMEDIATE)');
        $this->addSql('INSERT INTO category_assignment_rule (id, name, rule, type, flags, transaction_field, priority, active, category_id) SELECT id, name, rule, type, flags, transaction_field, priority, active, category_id FROM __temp__category_assignment_rule');
        $this->addSql('DROP TABLE __temp__category_assignment_rule');
        $this->addSql('CREATE INDEX IDX_45573D0212469DE2 ON category_assignment_rule (category_id)');
        $this->addSql('CREATE TEMPORARY TABLE __temp__category_group AS SELECT id, name, color, budget, show_on_overview, fixed_cost FROM category_group');
        $this->addSql('DROP TABLE category_group');
        $this->addSql('CREATE TABLE category_group (id INTEGER PRIMARY KEY AUTOINCREMENT NOT NULL, name VARCHAR(255) NOT NULL COLLATE "NOCASE", color VARCHAR(255) DEFAULT NULL, budget INTEGER DEFAULT NULL, show_on_overview BOOLEAN DEFAULT 1 NOT NULL, fixed_cost BOOLEAN DEFAULT 0 NOT NULL)');
        $this->addSql('INSERT INTO category_group (id, name, color, budget, show_on_overview, fixed_cost) SELECT id, name, color, budget, show_on_overview, fixed_cost FROM __temp__category_group');
        $this->addSql('DROP TABLE __temp__category_group');
        $this->addSql('CREATE TEMPORARY TABLE __temp__stock_champion AS SELECT id, name, wkn, industry, geo_pak10, profit_consistency, loss_ratio, dividend_yield, share_price, gd200, trend, comment FROM stock_champion');
        $this->addSql('DROP TABLE stock_champion');
        $this->addSql('CREATE TABLE stock_champion (id INTEGER PRIMARY KEY AUTOINCREMENT NOT NULL, name VARCHAR(255) NOT NULL COLLATE "NOCASE", wkn VARCHAR(255) NOT NULL, industry VARCHAR(255) NOT NULL COLLATE "NOCASE", geo_pak10 DOUBLE PRECISION NOT NULL, profit_consistency INTEGER NOT NULL, loss_ratio DOUBLE PRECISION NOT NULL, dividend_yield DOUBLE PRECISION NOT NULL, share_price DOUBLE PRECISION NOT NULL, gd200 DOUBLE PRECISION NOT NULL, trend VARCHAR(255) NOT NULL, comment VARCHAR(255) NOT NULL)');
        $this->addSql('INSERT INTO stock_champion (id, name, wkn, industry, geo_pak10, profit_consistency, loss_ratio, dividend_yield, share_price, gd200, trend, comment) SELECT id, name, wkn, industry, geo_pak10, profit_consistency, loss_ratio, dividend_yield, share_price, gd200, trend, comment FROM __temp__stock_champion');
        $this->addSql('DROP TABLE __temp__stock_champion');
        $this->addSql('CREATE TEMPORARY TABLE __temp__sub_account AS SELECT id, iban, account_number, description, enabled, account_usage, account_id, clearing_account_id FROM sub_account');
        $this->addSql('DROP TABLE sub_account');
        $this->addSql('CREATE TABLE sub_account (id INTEGER PRIMARY KEY AUTOINCREMENT NOT NULL, iban VARCHAR(255) NOT NULL, account_number VARCHAR(255) NOT NULL, description VARCHAR(255) DEFAULT NULL COLLATE "NOCASE", enabled BOOLEAN NOT NULL, account_usage VARCHAR(16) DEFAULT \'checking\' NOT NULL, account_id INTEGER NOT NULL, clearing_account_id INTEGER DEFAULT NULL, CONSTRAINT FK_2EE0A509B6B5FBA FOREIGN KEY (account_id) REFERENCES account (id) ON UPDATE NO ACTION ON DELETE NO ACTION NOT DEFERRABLE INITIALLY IMMEDIATE, CONSTRAINT FK_2EE0A504EAB9527 FOREIGN KEY (clearing_account_id) REFERENCES sub_account (id) ON UPDATE NO ACTION ON DELETE SET NULL NOT DEFERRABLE INITIALLY IMMEDIATE)');
        $this->addSql('INSERT INTO sub_account (id, iban, account_number, description, enabled, account_usage, account_id, clearing_account_id) SELECT id, iban, account_number, description, enabled, account_usage, account_id, clearing_account_id FROM __temp__sub_account');
        $this->addSql('DROP TABLE __temp__sub_account');
        $this->addSql('CREATE INDEX IDX_2EE0A504EAB9527 ON sub_account (clearing_account_id)');
        $this->addSql('CREATE INDEX IDX_2EE0A509B6B5FBA ON sub_account (account_id)');
        $this->addSql('COMMIT');
        $this->addSql('PRAGMA foreign_keys = ON');
    }

    public function postUp(Schema $schema): void
    {
        $this->checkForeignKeys();
    }

    public function postDown(Schema $schema): void
    {
        $this->checkForeignKeys();
    }

    private function checkForeignKeys(): void
    {
        $violations = $this->connection->fetchAllAssociative('PRAGMA foreign_key_check');
        if ([] !== $violations) {
            throw new \RuntimeException(sprintf('%d rows point to rows that do not exist, first in table %s.', count($violations), $violations[0]['table']));
        }
    }

    public function down(Schema $schema): void
    {
        $this->addSql('PRAGMA foreign_keys = OFF');
        $this->addSql('BEGIN');
        $this->addSql('CREATE TEMPORARY TABLE __temp__account AS SELECT id, name, bic, bank_code, url, tan_media_name, tan_mechanism, username, password, website, logo_path, created_at, last_fetched_at FROM account');
        $this->addSql('DROP TABLE account');
        $this->addSql('CREATE TABLE account (id INTEGER PRIMARY KEY AUTOINCREMENT NOT NULL, name VARCHAR(255) NOT NULL, bic VARCHAR(255) NOT NULL, bank_code VARCHAR(255) NOT NULL, url VARCHAR(255) NOT NULL, tan_media_name VARCHAR(255) DEFAULT NULL, tan_mechanism VARCHAR(255) DEFAULT NULL, username VARCHAR(255) NOT NULL, password VARCHAR(255) NOT NULL, website VARCHAR(255) DEFAULT NULL, logo_path VARCHAR(255) DEFAULT NULL, created_at DATETIME DEFAULT NULL, last_fetched_at DATETIME DEFAULT NULL)');
        $this->addSql('INSERT INTO account (id, name, bic, bank_code, url, tan_media_name, tan_mechanism, username, password, website, logo_path, created_at, last_fetched_at) SELECT id, name, bic, bank_code, url, tan_media_name, tan_mechanism, username, password, website, logo_path, created_at, last_fetched_at FROM __temp__account');
        $this->addSql('DROP TABLE __temp__account');
        $this->addSql('CREATE TEMPORARY TABLE __temp__category AS SELECT id, name, tree_ignore, dashboard_ignore, savings, category_group_id FROM category');
        $this->addSql('DROP TABLE category');
        $this->addSql('CREATE TABLE category (id INTEGER PRIMARY KEY AUTOINCREMENT NOT NULL, name VARCHAR(255) NOT NULL, tree_ignore BOOLEAN DEFAULT NULL, dashboard_ignore BOOLEAN DEFAULT NULL, savings BOOLEAN DEFAULT 0 NOT NULL, category_group_id INTEGER DEFAULT NULL, CONSTRAINT FK_64C19C1492E5D3C FOREIGN KEY (category_group_id) REFERENCES category_group (id) NOT DEFERRABLE INITIALLY IMMEDIATE)');
        $this->addSql('INSERT INTO category (id, name, tree_ignore, dashboard_ignore, savings, category_group_id) SELECT id, name, tree_ignore, dashboard_ignore, savings, category_group_id FROM __temp__category');
        $this->addSql('DROP TABLE __temp__category');
        $this->addSql('CREATE INDEX IDX_64C19C1492E5D3C ON category (category_group_id)');
        $this->addSql('CREATE TEMPORARY TABLE __temp__category_assignment_rule AS SELECT id, name, rule, type, flags, transaction_field, priority, active, category_id FROM category_assignment_rule');
        $this->addSql('DROP TABLE category_assignment_rule');
        $this->addSql('CREATE TABLE category_assignment_rule (id INTEGER PRIMARY KEY AUTOINCREMENT NOT NULL, name VARCHAR(255) DEFAULT \'\' NOT NULL, rule VARCHAR(255) NOT NULL, type INTEGER NOT NULL, flags VARCHAR(8) DEFAULT \'i\' NOT NULL, transaction_field INTEGER NOT NULL, priority INTEGER DEFAULT 3 NOT NULL, active BOOLEAN DEFAULT 1 NOT NULL, category_id INTEGER NOT NULL, CONSTRAINT FK_45573D0212469DE2 FOREIGN KEY (category_id) REFERENCES category (id) NOT DEFERRABLE INITIALLY IMMEDIATE)');
        $this->addSql('INSERT INTO category_assignment_rule (id, name, rule, type, flags, transaction_field, priority, active, category_id) SELECT id, name, rule, type, flags, transaction_field, priority, active, category_id FROM __temp__category_assignment_rule');
        $this->addSql('DROP TABLE __temp__category_assignment_rule');
        $this->addSql('CREATE INDEX IDX_45573D0212469DE2 ON category_assignment_rule (category_id)');
        $this->addSql('CREATE TEMPORARY TABLE __temp__category_group AS SELECT id, name, color, budget, show_on_overview, fixed_cost FROM category_group');
        $this->addSql('DROP TABLE category_group');
        $this->addSql('CREATE TABLE category_group (id INTEGER PRIMARY KEY AUTOINCREMENT NOT NULL, name VARCHAR(255) NOT NULL, color VARCHAR(255) DEFAULT NULL, budget INTEGER DEFAULT NULL, show_on_overview BOOLEAN DEFAULT 1 NOT NULL, fixed_cost BOOLEAN DEFAULT 0 NOT NULL)');
        $this->addSql('INSERT INTO category_group (id, name, color, budget, show_on_overview, fixed_cost) SELECT id, name, color, budget, show_on_overview, fixed_cost FROM __temp__category_group');
        $this->addSql('DROP TABLE __temp__category_group');
        $this->addSql('CREATE TEMPORARY TABLE __temp__stock_champion AS SELECT id, name, wkn, industry, geo_pak10, profit_consistency, loss_ratio, dividend_yield, share_price, gd200, trend, comment FROM stock_champion');
        $this->addSql('DROP TABLE stock_champion');
        $this->addSql('CREATE TABLE stock_champion (id INTEGER PRIMARY KEY AUTOINCREMENT NOT NULL, name VARCHAR(255) NOT NULL, wkn VARCHAR(255) NOT NULL, industry VARCHAR(255) NOT NULL, geo_pak10 DOUBLE PRECISION NOT NULL, profit_consistency INTEGER NOT NULL, loss_ratio DOUBLE PRECISION NOT NULL, dividend_yield DOUBLE PRECISION NOT NULL, share_price DOUBLE PRECISION NOT NULL, gd200 DOUBLE PRECISION NOT NULL, trend VARCHAR(255) NOT NULL, comment VARCHAR(255) NOT NULL)');
        $this->addSql('INSERT INTO stock_champion (id, name, wkn, industry, geo_pak10, profit_consistency, loss_ratio, dividend_yield, share_price, gd200, trend, comment) SELECT id, name, wkn, industry, geo_pak10, profit_consistency, loss_ratio, dividend_yield, share_price, gd200, trend, comment FROM __temp__stock_champion');
        $this->addSql('DROP TABLE __temp__stock_champion');
        $this->addSql('CREATE TEMPORARY TABLE __temp__sub_account AS SELECT id, iban, account_number, description, enabled, account_usage, account_id, clearing_account_id FROM sub_account');
        $this->addSql('DROP TABLE sub_account');
        $this->addSql('CREATE TABLE sub_account (id INTEGER PRIMARY KEY AUTOINCREMENT NOT NULL, iban VARCHAR(255) NOT NULL, account_number VARCHAR(255) NOT NULL, description VARCHAR(255) DEFAULT NULL, enabled BOOLEAN NOT NULL, account_usage VARCHAR(16) DEFAULT \'checking\' NOT NULL, account_id INTEGER NOT NULL, clearing_account_id INTEGER DEFAULT NULL, CONSTRAINT FK_2EE0A509B6B5FBA FOREIGN KEY (account_id) REFERENCES account (id) NOT DEFERRABLE INITIALLY IMMEDIATE, CONSTRAINT FK_2EE0A504EAB9527 FOREIGN KEY (clearing_account_id) REFERENCES sub_account (id) ON DELETE SET NULL NOT DEFERRABLE INITIALLY IMMEDIATE)');
        $this->addSql('INSERT INTO sub_account (id, iban, account_number, description, enabled, account_usage, account_id, clearing_account_id) SELECT id, iban, account_number, description, enabled, account_usage, account_id, clearing_account_id FROM __temp__sub_account');
        $this->addSql('DROP TABLE __temp__sub_account');
        $this->addSql('CREATE INDEX IDX_2EE0A509B6B5FBA ON sub_account (account_id)');
        $this->addSql('CREATE INDEX IDX_2EE0A504EAB9527 ON sub_account (clearing_account_id)');
        $this->addSql('COMMIT');
        $this->addSql('PRAGMA foreign_keys = ON');
    }
}
