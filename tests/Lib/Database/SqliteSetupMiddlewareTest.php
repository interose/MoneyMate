<?php

namespace App\Tests\Lib\Database;

use App\Tests\Support\AppWebTestCase;
use Doctrine\DBAL\Exception\ForeignKeyConstraintViolationException;

class SqliteSetupMiddlewareTest extends AppWebTestCase
{
    public function testConnectionSettings(): void
    {
        $row = $this->em->getConnection()->fetchAssociative(
            'SELECT f.foreign_keys, b.timeout FROM pragma_foreign_keys() f, pragma_busy_timeout() b'
        );

        self::assertSame(['foreign_keys' => 1, 'timeout' => 5000], $row);
    }

    public function testForeignKeysAreEnforced(): void
    {
        $this->expectException(ForeignKeyConstraintViolationException::class);

        $this->em->getConnection()->executeStatement(
            'INSERT INTO split_transaction (amount, description, transaction_id, category_id) VALUES (100, ?, ?, ?)',
            ['part of nothing', 999999999, 999999999],
        );
    }
}
