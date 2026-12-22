<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Auto-generated Migration: Please modify to your needs!
 */
final class Version20261221142131 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'SQLite baseline: the whole schema (the MySQL history ends here, data comes over with app:import-mysql)';
    }

    public function up(Schema $schema): void
    {
        // this up() migration is auto-generated, please modify it to your needs
        $this->addSql('CREATE TABLE account (id INTEGER PRIMARY KEY AUTOINCREMENT NOT NULL, name VARCHAR(255) NOT NULL, bic VARCHAR(255) NOT NULL, bank_code VARCHAR(255) NOT NULL, url VARCHAR(255) NOT NULL, tan_media_name VARCHAR(255) DEFAULT NULL, tan_mechanism VARCHAR(255) DEFAULT NULL, username VARCHAR(255) NOT NULL, password VARCHAR(255) NOT NULL, website VARCHAR(255) DEFAULT NULL, logo_path VARCHAR(255) DEFAULT NULL, created_at DATETIME DEFAULT NULL, last_fetched_at DATETIME DEFAULT NULL)');
        $this->addSql('CREATE TABLE asset (id INTEGER PRIMARY KEY AUTOINCREMENT NOT NULL, isin VARCHAR(12) NOT NULL, wkn VARCHAR(12) DEFAULT NULL, name VARCHAR(255) NOT NULL, type VARCHAR(8) NOT NULL, ticker VARCHAR(24) DEFAULT NULL, price_currency VARCHAR(3) DEFAULT NULL, ticker_checked_at DATETIME DEFAULT NULL, country VARCHAR(2) DEFAULT NULL, sector VARCHAR(64) DEFAULT NULL, ter NUMERIC(5, 2) DEFAULT NULL, profile_checked_at DATETIME DEFAULT NULL)');
        $this->addSql('CREATE UNIQUE INDEX uniq_asset_isin ON asset (isin)');
        $this->addSql('CREATE TABLE asset_price (id INTEGER PRIMARY KEY AUTOINCREMENT NOT NULL, price_date DATE NOT NULL, close NUMERIC(18, 4) NOT NULL, asset_id INTEGER NOT NULL, CONSTRAINT FK_5F930C9E5DA1941 FOREIGN KEY (asset_id) REFERENCES asset (id) ON DELETE CASCADE NOT DEFERRABLE INITIALLY IMMEDIATE)');
        $this->addSql('CREATE UNIQUE INDEX uniq_asset_price_day ON asset_price (asset_id, price_date)');
        $this->addSql('CREATE INDEX IDX_5F930C9E5DA1941 ON asset_price (asset_id)');
        $this->addSql('CREATE TABLE asset_transaction (id INTEGER PRIMARY KEY AUTOINCREMENT NOT NULL, type VARCHAR(8) NOT NULL, transaction_date DATE NOT NULL, quantity NUMERIC(18, 6) DEFAULT NULL, amount INTEGER NOT NULL, ignored BOOLEAN DEFAULT 0 NOT NULL, depot_id INTEGER NOT NULL, asset_id INTEGER NOT NULL, transaction_id INTEGER DEFAULT NULL, CONSTRAINT FK_F94F5CD88510D4DE FOREIGN KEY (depot_id) REFERENCES sub_account (id) ON DELETE CASCADE NOT DEFERRABLE INITIALLY IMMEDIATE, CONSTRAINT FK_F94F5CD85DA1941 FOREIGN KEY (asset_id) REFERENCES asset (id) NOT DEFERRABLE INITIALLY IMMEDIATE, CONSTRAINT FK_F94F5CD82FC0CB0F FOREIGN KEY (transaction_id) REFERENCES bank_transaction (id) ON DELETE CASCADE NOT DEFERRABLE INITIALLY IMMEDIATE)');
        $this->addSql('CREATE UNIQUE INDEX UNIQ_F94F5CD82FC0CB0F ON asset_transaction (transaction_id)');
        $this->addSql('CREATE INDEX idx_asset_transaction_date ON asset_transaction (transaction_date)');
        $this->addSql('CREATE INDEX IDX_F94F5CD88510D4DE ON asset_transaction (depot_id)');
        $this->addSql('CREATE INDEX IDX_F94F5CD85DA1941 ON asset_transaction (asset_id)');
        $this->addSql('CREATE TABLE bank_transaction (id INTEGER PRIMARY KEY AUTOINCREMENT NOT NULL, booking_date DATETIME NOT NULL, valuta_date DATETIME NOT NULL, amount INTEGER NOT NULL, credit_debit VARCHAR(255) DEFAULT NULL, booking_text VARCHAR(255) DEFAULT NULL, description VARCHAR(255) DEFAULT NULL, description_raw VARCHAR(255) DEFAULT NULL, bank_code VARCHAR(255) DEFAULT NULL, account_number VARCHAR(255) DEFAULT NULL, name VARCHAR(255) DEFAULT NULL, checksum VARCHAR(255) NOT NULL, category_id INTEGER DEFAULT NULL, sub_account_id INTEGER DEFAULT NULL, pay_pal_transaction_id INTEGER DEFAULT NULL, CONSTRAINT FK_50BCB3AE12469DE2 FOREIGN KEY (category_id) REFERENCES category (id) NOT DEFERRABLE INITIALLY IMMEDIATE, CONSTRAINT FK_50BCB3AEB7A0CC77 FOREIGN KEY (sub_account_id) REFERENCES sub_account (id) NOT DEFERRABLE INITIALLY IMMEDIATE, CONSTRAINT FK_50BCB3AE1275951F FOREIGN KEY (pay_pal_transaction_id) REFERENCES pay_pal_transaction (id) NOT DEFERRABLE INITIALLY IMMEDIATE)');
        $this->addSql('CREATE UNIQUE INDEX UNIQ_50BCB3AE1275951F ON bank_transaction (pay_pal_transaction_id)');
        $this->addSql('CREATE INDEX IDX_50BCB3AE12469DE2 ON bank_transaction (category_id)');
        $this->addSql('CREATE INDEX IDX_50BCB3AEB7A0CC77 ON bank_transaction (sub_account_id)');
        $this->addSql('CREATE TABLE category (id INTEGER PRIMARY KEY AUTOINCREMENT NOT NULL, name VARCHAR(255) NOT NULL, tree_ignore BOOLEAN DEFAULT NULL, dashboard_ignore BOOLEAN DEFAULT NULL, savings BOOLEAN DEFAULT 0 NOT NULL, category_group_id INTEGER DEFAULT NULL, CONSTRAINT FK_64C19C1492E5D3C FOREIGN KEY (category_group_id) REFERENCES category_group (id) NOT DEFERRABLE INITIALLY IMMEDIATE)');
        $this->addSql('CREATE INDEX IDX_64C19C1492E5D3C ON category (category_group_id)');
        $this->addSql('CREATE TABLE category_assignment_rule (id INTEGER PRIMARY KEY AUTOINCREMENT NOT NULL, name VARCHAR(255) DEFAULT \'\' NOT NULL, rule VARCHAR(255) NOT NULL, type INTEGER NOT NULL, flags VARCHAR(8) DEFAULT \'i\' NOT NULL, transaction_field INTEGER NOT NULL, priority INTEGER DEFAULT 3 NOT NULL, active BOOLEAN DEFAULT 1 NOT NULL, category_id INTEGER NOT NULL, CONSTRAINT FK_45573D0212469DE2 FOREIGN KEY (category_id) REFERENCES category (id) NOT DEFERRABLE INITIALLY IMMEDIATE)');
        $this->addSql('CREATE INDEX IDX_45573D0212469DE2 ON category_assignment_rule (category_id)');
        $this->addSql('CREATE TABLE category_group (id INTEGER PRIMARY KEY AUTOINCREMENT NOT NULL, name VARCHAR(255) NOT NULL, color VARCHAR(255) DEFAULT NULL, budget INTEGER DEFAULT NULL, show_on_overview BOOLEAN DEFAULT 1 NOT NULL, fixed_cost BOOLEAN DEFAULT 0 NOT NULL)');
        $this->addSql('CREATE TABLE current_balance (id INTEGER PRIMARY KEY AUTOINCREMENT NOT NULL, balance INTEGER NOT NULL, subaccount_id INTEGER NOT NULL, CONSTRAINT FK_6F99A7BC4FAB819 FOREIGN KEY (subaccount_id) REFERENCES sub_account (id) NOT DEFERRABLE INITIALLY IMMEDIATE)');
        $this->addSql('CREATE UNIQUE INDEX UNIQ_6F99A7BC4FAB819 ON current_balance (subaccount_id)');
        $this->addSql('CREATE TABLE holding_snapshot (id INTEGER PRIMARY KEY AUTOINCREMENT NOT NULL, snapshot_date DATE NOT NULL, quantity NUMERIC(18, 6) NOT NULL, price NUMERIC(18, 4) DEFAULT NULL, acquisition_price NUMERIC(18, 4) DEFAULT NULL, currency VARCHAR(3) DEFAULT NULL, value INTEGER NOT NULL, fetched_at DATETIME NOT NULL, sub_account_id INTEGER NOT NULL, asset_id INTEGER NOT NULL, CONSTRAINT FK_B8DBC17AB7A0CC77 FOREIGN KEY (sub_account_id) REFERENCES sub_account (id) ON DELETE CASCADE NOT DEFERRABLE INITIALLY IMMEDIATE, CONSTRAINT FK_B8DBC17A5DA1941 FOREIGN KEY (asset_id) REFERENCES asset (id) NOT DEFERRABLE INITIALLY IMMEDIATE)');
        $this->addSql('CREATE INDEX idx_holding_date ON holding_snapshot (snapshot_date)');
        $this->addSql('CREATE UNIQUE INDEX uniq_holding_day ON holding_snapshot (sub_account_id, asset_id, snapshot_date)');
        $this->addSql('CREATE INDEX IDX_B8DBC17AB7A0CC77 ON holding_snapshot (sub_account_id)');
        $this->addSql('CREATE INDEX IDX_B8DBC17A5DA1941 ON holding_snapshot (asset_id)');
        $this->addSql('CREATE TABLE pay_pal_transaction (id INTEGER PRIMARY KEY AUTOINCREMENT NOT NULL, booking_date DATE NOT NULL, booking_time TIME NOT NULL, name VARCHAR(255) DEFAULT NULL, type VARCHAR(255) DEFAULT NULL, amount INTEGER NOT NULL, recipient VARCHAR(255) DEFAULT NULL, transaction_code VARCHAR(255) NOT NULL, article_description VARCHAR(255) DEFAULT NULL, article_number VARCHAR(255) DEFAULT NULL, associated_transaction_code VARCHAR(255) DEFAULT NULL, invoice_number VARCHAR(255) DEFAULT NULL)');
        $this->addSql('CREATE TABLE setting (id INTEGER PRIMARY KEY AUTOINCREMENT NOT NULL, name VARCHAR(255) NOT NULL, value VARCHAR(255) NOT NULL)');
        $this->addSql('CREATE UNIQUE INDEX UNIQ_9F74B8985E237E06 ON setting (name)');
        $this->addSql('CREATE TABLE split_transaction (id INTEGER PRIMARY KEY AUTOINCREMENT NOT NULL, amount INTEGER NOT NULL, description VARCHAR(255) NOT NULL, transaction_id INTEGER NOT NULL, category_id INTEGER NOT NULL, CONSTRAINT FK_29F52C6F2FC0CB0F FOREIGN KEY (transaction_id) REFERENCES bank_transaction (id) NOT DEFERRABLE INITIALLY IMMEDIATE, CONSTRAINT FK_29F52C6F12469DE2 FOREIGN KEY (category_id) REFERENCES category (id) NOT DEFERRABLE INITIALLY IMMEDIATE)');
        $this->addSql('CREATE INDEX IDX_29F52C6F2FC0CB0F ON split_transaction (transaction_id)');
        $this->addSql('CREATE INDEX IDX_29F52C6F12469DE2 ON split_transaction (category_id)');
        $this->addSql('CREATE TABLE stock_champion (id INTEGER PRIMARY KEY AUTOINCREMENT NOT NULL, name VARCHAR(255) NOT NULL, wkn VARCHAR(255) NOT NULL, industry VARCHAR(255) NOT NULL, geo_pak10 DOUBLE PRECISION NOT NULL, profit_consistency INTEGER NOT NULL, loss_ratio DOUBLE PRECISION NOT NULL, dividend_yield DOUBLE PRECISION NOT NULL, share_price DOUBLE PRECISION NOT NULL, gd200 DOUBLE PRECISION NOT NULL, trend VARCHAR(255) NOT NULL, comment VARCHAR(255) NOT NULL)');
        $this->addSql('CREATE TABLE sub_account (id INTEGER PRIMARY KEY AUTOINCREMENT NOT NULL, iban VARCHAR(255) NOT NULL, account_number VARCHAR(255) NOT NULL, description VARCHAR(255) DEFAULT NULL, enabled BOOLEAN NOT NULL, account_usage VARCHAR(16) DEFAULT \'checking\' NOT NULL, account_id INTEGER NOT NULL, clearing_account_id INTEGER DEFAULT NULL, CONSTRAINT FK_2EE0A509B6B5FBA FOREIGN KEY (account_id) REFERENCES account (id) NOT DEFERRABLE INITIALLY IMMEDIATE, CONSTRAINT FK_2EE0A504EAB9527 FOREIGN KEY (clearing_account_id) REFERENCES sub_account (id) ON DELETE SET NULL NOT DEFERRABLE INITIALLY IMMEDIATE)');
        $this->addSql('CREATE INDEX IDX_2EE0A509B6B5FBA ON sub_account (account_id)');
        $this->addSql('CREATE INDEX IDX_2EE0A504EAB9527 ON sub_account (clearing_account_id)');
        $this->addSql('CREATE TABLE transfer (id INTEGER PRIMARY KEY AUTOINCREMENT NOT NULL, info VARCHAR(255) NOT NULL, name VARCHAR(255) NOT NULL, iban VARCHAR(255) NOT NULL, bic VARCHAR(255) NOT NULL, bank_name VARCHAR(255) NOT NULL, amount INTEGER NOT NULL, execution_date DATE NOT NULL)');
    }

    public function down(Schema $schema): void
    {
        // this down() migration is auto-generated, please modify it to your needs
        // children before parents: SQLite checks the foreign keys on DROP
        $this->addSql('DROP TABLE asset_price');
        $this->addSql('DROP TABLE asset_transaction');
        $this->addSql('DROP TABLE holding_snapshot');
        $this->addSql('DROP TABLE split_transaction');
        $this->addSql('DROP TABLE current_balance');
        $this->addSql('DROP TABLE category_assignment_rule');
        $this->addSql('DROP TABLE bank_transaction');
        $this->addSql('DROP TABLE pay_pal_transaction');
        $this->addSql('DROP TABLE category');
        $this->addSql('DROP TABLE category_group');
        $this->addSql('DROP TABLE sub_account');
        $this->addSql('DROP TABLE account');
        $this->addSql('DROP TABLE asset');
        $this->addSql('DROP TABLE setting');
        $this->addSql('DROP TABLE stock_champion');
        $this->addSql('DROP TABLE transfer');
    }
}
