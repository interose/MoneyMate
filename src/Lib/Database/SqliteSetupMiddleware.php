<?php

namespace App\Lib\Database;

use Doctrine\Bundle\DoctrineBundle\Attribute\AsMiddleware;
use Doctrine\DBAL\Driver;
use Doctrine\DBAL\Driver\Connection;
use Doctrine\DBAL\Driver\Middleware;
use Doctrine\DBAL\Driver\Middleware\AbstractDriverMiddleware;

/**
 * Settings SQLite only keeps per connection:
 * - foreign keys are ignored unless switched on
 * - WAL lets the TAN poll read while a price update writes
 * - busy_timeout waits for a lock instead of failing at once
 * - like() and the NOCASE collation follow German text rules (SqliteText)
 */
#[AsMiddleware]
final class SqliteSetupMiddleware implements Middleware
{
    public function wrap(Driver $driver): Driver
    {
        return new class($driver) extends AbstractDriverMiddleware {
            public function connect(#[\SensitiveParameter] array $params): Connection
            {
                $connection = parent::connect($params);
                $connection->exec('PRAGMA foreign_keys = ON');
                $connection->exec('PRAGMA busy_timeout = 5000');
                $connection->exec('PRAGMA journal_mode = WAL');

                $pdo = $connection->getNativeConnection();
                if ($pdo instanceof \Pdo\Sqlite) {
                    $pdo->createFunction('like', SqliteText::like(...), -1, \Pdo\Sqlite::DETERMINISTIC);
                    // Columns mapped with collation NOCASE sort in German order. Without this
                    // connection (e.g. the sqlite3 tool) SQLite falls back to its ASCII NOCASE.
                    $pdo->createCollation('NOCASE', SqliteText::compare(...));
                }

                return $connection;
            }
        };
    }
}
