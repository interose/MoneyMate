<?php

namespace App\Tests\Lib\Backup;

use App\Lib\Backup\DatabaseBackup;
use App\Tests\Support\AppWebTestCase;
use Symfony\Component\Filesystem\Filesystem;

class DatabaseBackupTest extends AppWebTestCase
{
    private string $dir;

    protected function setUp(): void
    {
        parent::setUp();
        $this->dir = sys_get_temp_dir().'/moneymate-backup-test-'.bin2hex(random_bytes(4)).'/backups';
    }

    protected function tearDown(): void
    {
        (new Filesystem())->remove(\dirname($this->dir));
        parent::tearDown();
    }

    public function testDailyBackupIsAConsistentCopyMadeOncePerDay(): void
    {
        $backup = $this->backup();
        $today = new \DateTimeImmutable('2026-12-22 09:00');

        $file = $backup->dailyIfDue($today);

        self::assertSame($this->dir.'/moneymate-2026-12-22.db', $file);
        self::assertSame('0600', substr(\sprintf('%o', fileperms($file)), -4));
        self::assertSame('0700', substr(\sprintf('%o', fileperms($this->dir)), -4));
        $copy = new \PDO('sqlite:'.$file);
        self::assertSame('ok', $copy->query('PRAGMA integrity_check')->fetchColumn());
        self::assertSame(
            (int) $this->em->getConnection()->fetchOne('SELECT count(*) FROM bank_transaction'),
            (int) $copy->query('SELECT count(*) FROM bank_transaction')->fetchColumn(),
        );
        self::assertNull($backup->dailyIfDue($today->modify('+5 hours')), 'second request of the day');
        self::assertSame([], glob($this->dir.'/*.part'));
    }

    public function testOnlyTheNewestDailyBackupsAreKept(): void
    {
        mkdir($this->dir, 0700, true);
        $day = new \DateTimeImmutable('2026-11-01');
        for ($i = 0; $i < DatabaseBackup::KEEP_DAILY + 2; ++$i) {
            touch($this->dir.'/moneymate-'.$day->modify("+$i days")->format('Y-m-d').'.db');
        }
        $others = ['moneymate-20261101-101500-before-migration.db', 'notes.txt'];
        foreach ($others as $other) {
            touch($this->dir.'/'.$other);
        }

        $this->backup()->dailyIfDue(new \DateTimeImmutable('2026-12-22'));

        $daily = array_map('basename', glob($this->dir.'/moneymate-????-??-??.db'));
        self::assertCount(DatabaseBackup::KEEP_DAILY, $daily);
        self::assertSame('moneymate-2026-11-04.db', $daily[0], 'the three oldest are gone');
        self::assertSame('moneymate-2026-12-22.db', end($daily));
        foreach ($others as $other) {
            self::assertFileExists($this->dir.'/'.$other, 'only daily backups are pruned');
        }
        self::assertSame(DatabaseBackup::KEEP_DAILY, $this->backup()->dailyStatus()['count']);
    }

    public function testNothingHappensWhenDailyBackupsAreOff(): void
    {
        self::assertNull($this->backup(false)->dailyIfDue());
        self::assertDirectoryDoesNotExist($this->dir);
        self::assertSame(['count' => 0, 'last' => null], $this->backup(false)->dailyStatus());
    }

    public function testExportIsAFreshCopy(): void
    {
        $file = $this->backup(false)->export();

        self::assertStringStartsWith($this->dir.'/.export-', $file);
        self::assertSame("SQLite format 3\0", file_get_contents($file, false, null, 0, 16));
    }

    private function backup(bool $daily = true): DatabaseBackup
    {
        return new DatabaseBackup($this->em->getConnection(), $this->dir, $daily);
    }
}
