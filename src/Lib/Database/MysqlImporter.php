<?php

namespace App\Lib\Database;

use Doctrine\DBAL\Connection;

/**
 * One-time move of the data from the old MySQL database into the SQLite database.
 *
 * Copies every table row by row with the same ids. Values are not converted or decrypted:
 * the encrypted bank credentials keep working as long as APP_DB_ENCRYPTION_KEY stays the same.
 * Delete this class and its command once the move is done (doc/macos-app-plan.md, 1.8).
 */
final class MysqlImporter
{
    /** The last migration of the MySQL history: the columns of the source must match the SQLite baseline. */
    public const LAST_MYSQL_VERSION = 'DoctrineMigrations\Version20261221121109';

    /** Tables that are named differently in SQLite (source => target). */
    private const RENAMED = ['transaction' => 'bank_transaction'];

    private const SKIPPED = ['doctrine_migration_versions', 'messenger_messages'];

    /**
     * @return list<string> what is wrong; empty when the import can start
     */
    public function check(Connection $source, Connection $target): array
    {
        $problems = [];

        $sourceTables = $this->tableNames($source);
        if (!in_array('doctrine_migration_versions', $sourceTables, true)) {
            $problems[] = 'The source has no doctrine_migration_versions table.';
        } else {
            $version = $source->fetchOne('SELECT MAX(version) FROM doctrine_migration_versions');
            if (self::LAST_MYSQL_VERSION !== $version) {
                $problems[] = sprintf('The source is at migration %s, expected %s. Migrate it on the main branch first.', $version ?: 'none', self::LAST_MYSQL_VERSION);
            }
        }

        $targetTables = $this->targetTables($target);
        if ([] === $targetTables) {
            $problems[] = 'The target has no tables. Run "make prepare-db" first.';
        }
        foreach ($targetTables as $table) {
            if ((int) $target->fetchOne('SELECT COUNT(*) FROM '.$target->quoteSingleIdentifier($table)) > 0) {
                $problems[] = sprintf('The target table %s is not empty.', $table);
            }
        }

        foreach ($targetTables as $table) {
            $sourceTable = $this->sourceName($table);
            if (!in_array($sourceTable, $sourceTables, true)) {
                $problems[] = sprintf('The source has no table %s.', $sourceTable);
                continue;
            }
            $missing = array_diff($this->columns($target, $table), $this->columns($source, $sourceTable));
            if ([] !== $missing) {
                $problems[] = sprintf('The source table %s lacks the columns %s.', $sourceTable, implode(', ', $missing));
            }
        }

        return $problems;
    }

    /**
     * Copies all rows in one transaction; nothing is kept when anything fails.
     *
     * @return array<string, array{source: int, target: int}> row counts per target table
     */
    public function import(Connection $source, Connection $target): array
    {
        $tables = $this->targetTables($target);

        // Foreign keys off while copying, so neither the order of the tables nor self-references
        // (sub_account.clearing_account_id) matter. SQLite ignores this pragma inside a transaction.
        $target->executeStatement('PRAGMA foreign_keys = OFF');
        try {
            $target->transactional(function () use ($source, $target, $tables): void {
                foreach ($tables as $table) {
                    $this->copyTable($source, $target, $this->sourceName($table), $table);
                }

                $violations = $target->fetchAllAssociative('PRAGMA foreign_key_check');
                if ([] !== $violations) {
                    throw new \RuntimeException(sprintf('%d rows point to rows that do not exist, first in table %s. Nothing was imported.', count($violations), $violations[0]['table']));
                }
            });
        } finally {
            $target->executeStatement('PRAGMA foreign_keys = ON');
        }

        $counts = [];
        foreach ($tables as $table) {
            $counts[$table] = [
                'source' => (int) $source->fetchOne('SELECT COUNT(*) FROM '.$source->quoteSingleIdentifier($this->sourceName($table))),
                'target' => (int) $target->fetchOne('SELECT COUNT(*) FROM '.$target->quoteSingleIdentifier($table)),
            ];
        }

        return $counts;
    }

    private function copyTable(Connection $source, Connection $target, string $sourceTable, string $targetTable): void
    {
        $columns = $this->columns($target, $targetTable);

        $select = sprintf(
            'SELECT %s FROM %s',
            implode(', ', array_map($source->quoteSingleIdentifier(...), $columns)),
            $source->quoteSingleIdentifier($sourceTable),
        );
        $insert = $target->prepare(sprintf(
            'INSERT INTO %s (%s) VALUES (%s)',
            $target->quoteSingleIdentifier($targetTable),
            implode(', ', array_map($target->quoteSingleIdentifier(...), $columns)),
            implode(', ', array_fill(0, count($columns), '?')),
        ));

        foreach ($source->iterateNumeric($select) as $row) {
            foreach ($row as $i => $value) {
                $insert->bindValue($i + 1, $value);
            }
            $insert->executeStatement();
        }
    }

    /**
     * @return list<string>
     */
    private function targetTables(Connection $target): array
    {
        $tables = array_values(array_filter(
            $this->tableNames($target),
            fn (string $table) => !in_array($table, self::SKIPPED, true) && !str_starts_with($table, 'sqlite_'),
        ));
        sort($tables);

        return $tables;
    }

    /**
     * @return list<string>
     */
    private function columns(Connection $connection, string $table): array
    {
        return array_values(array_map(
            fn ($column) => $column->getObjectName()->getIdentifier()->getValue(),
            $connection->createSchemaManager()->introspectTableColumnsByUnquotedName($table),
        ));
    }

    /**
     * @return list<string>
     */
    private function tableNames(Connection $connection): array
    {
        return array_map(
            fn ($name) => $name->getUnqualifiedName()->getValue(),
            $connection->createSchemaManager()->introspectTableNames(),
        );
    }

    private function sourceName(string $targetTable): string
    {
        return array_search($targetTable, self::RENAMED, true) ?: $targetTable;
    }
}
