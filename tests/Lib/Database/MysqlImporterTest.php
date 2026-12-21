<?php

namespace App\Tests\Lib\Database;

use App\Lib\Database\MysqlImporter;
use App\Lib\Database\SqliteSetupMiddleware;
use Doctrine\DBAL\Configuration;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\DriverManager;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

/**
 * The "MySQL" source is a copy of the test database shaped like the old MySQL one
 * (table transaction, last MySQL migration), so the test needs no MySQL server.
 */
class MysqlImporterTest extends KernelTestCase
{
    private string $dir;
    private Connection $source;
    private Connection $target;

    protected function setUp(): void
    {
        $this->dir = sys_get_temp_dir().'/mm-import-'.bin2hex(random_bytes(4));
        mkdir($this->dir);
        $testDb = static::getContainer()->get(Connection::class);

        $testDb->executeStatement('VACUUM INTO ?', [$this->dir.'/source.db']);
        $testDb->executeStatement('VACUUM INTO ?', [$this->dir.'/target.db']);
        static::ensureKernelShutdown();

        $this->source = $this->open('source.db');
        $this->source->executeStatement('ALTER TABLE bank_transaction RENAME TO "transaction"');
        $this->source->executeStatement('DELETE FROM doctrine_migration_versions');
        $this->source->insert('doctrine_migration_versions', ['version' => MysqlImporter::LAST_MYSQL_VERSION]);

        $this->target = $this->open('target.db');
        $this->target->executeStatement('PRAGMA foreign_keys = OFF');
        foreach ($this->target->createSchemaManager()->introspectTableNames() as $name) {
            $table = $name->getUnqualifiedName()->getValue();
            if ('doctrine_migration_versions' !== $table) {
                $this->target->executeStatement('DELETE FROM '.$this->target->quoteSingleIdentifier($table));
            }
        }
        $this->target->executeStatement('PRAGMA foreign_keys = ON');
    }

    protected function tearDown(): void
    {
        $this->source->close();
        $this->target->close();
        array_map('unlink', glob($this->dir.'/*'));
        rmdir($this->dir);
        parent::tearDown();
    }

    public function testCopiesEveryRowUnchanged(): void
    {
        $importer = new MysqlImporter();
        self::assertSame([], $importer->check($this->source, $this->target));

        $counts = $importer->import($this->source, $this->target);

        self::assertGreaterThan(0, $counts['bank_transaction']['target']);
        foreach ($counts as $table => $count) {
            self::assertSame($count['source'], $count['target'], $table);
        }
        $account = 'SELECT id, username, password, tan_mechanism FROM account ORDER BY id';
        self::assertSame($this->source->fetchAllAssociative($account), $this->target->fetchAllAssociative($account), 'encrypted credentials stay byte for byte');
        $bookings = 'SELECT id, valuta_date, amount, category_id FROM %s ORDER BY id';
        self::assertSame(
            $this->source->fetchAllAssociative(sprintf($bookings, '"transaction"')),
            $this->target->fetchAllAssociative(sprintf($bookings, 'bank_transaction')),
        );
        self::assertSame([], $this->target->fetchAllAssociative('PRAGMA foreign_key_check'));
        self::assertSame(1, (int) $this->target->fetchOne('SELECT * FROM pragma_foreign_keys()'), 'foreign keys are on again');
    }

    public function testRefusesAnOtherMigrationOrAFilledTarget(): void
    {
        $this->source->executeStatement('UPDATE doctrine_migration_versions SET version = ?', ['DoctrineMigrations\Version20261217154315']);
        $this->target->insert('setting', ['name' => 'leftover', 'value' => 'x']);

        $problems = (new MysqlImporter())->check($this->source, $this->target);

        self::assertCount(2, $problems);
        self::assertStringContainsString('Version20261217154315', $problems[0]);
        self::assertStringContainsString('setting is not empty', $problems[1]);
    }

    public function testBrokenReferencesImportNothing(): void
    {
        $this->source->executeStatement('PRAGMA foreign_keys = OFF');
        $this->source->executeStatement('UPDATE "transaction" SET category_id = 999999999 WHERE id = (SELECT MIN(id) FROM "transaction")');

        try {
            (new MysqlImporter())->import($this->source, $this->target);
            self::fail('The import should have stopped.');
        } catch (\RuntimeException $e) {
            self::assertStringContainsString('bank_transaction', $e->getMessage());
        }

        self::assertSame(0, (int) $this->target->fetchOne('SELECT COUNT(*) FROM bank_transaction'));
        self::assertSame(1, (int) $this->target->fetchOne('SELECT * FROM pragma_foreign_keys()'));
    }

    private function open(string $file): Connection
    {
        $config = (new Configuration())->setMiddlewares([new SqliteSetupMiddleware()]);

        return DriverManager::getConnection(['driver' => 'pdo_sqlite', 'path' => $this->dir.'/'.$file], $config);
    }
}
