<?php

namespace App\Lib\Backup;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\DriverManager;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Copies of the SQLite database in <data dir>/backups.
 *
 * VACUUM INTO writes a consistent copy while the app keeps running (WAL included). It runs on a
 * connection of its own, so it never sees an open transaction of the request.
 *
 * - daily: moneymate-<Y-m-d>.db, made after the first request of a day, the last KEEP_DAILY kept
 * - export: a temporary copy for the download in Settings
 * - before migrations: bin/moneymate-start (moneymate-<time>-before-migration.db, not touched here)
 */
final class DatabaseBackup
{
    public const KEEP_DAILY = 14;
    private const DAILY_GLOB = 'moneymate-[0-9][0-9][0-9][0-9]-[0-9][0-9]-[0-9][0-9].db';

    public function __construct(
        private readonly Connection $connection,
        #[Autowire('%app.data_dir%/backups')]
        private readonly string $directory,
        #[Autowire('%app.daily_backup%')]
        private readonly bool $dailyEnabled,
    ) {
    }

    public function directory(): string
    {
        return $this->directory;
    }

    /**
     * Today's copy if there is none yet; older daily copies beyond KEEP_DAILY are deleted.
     * Returns the new file, or null when nothing was due (or another request is making it).
     */
    public function dailyIfDue(?\DateTimeImmutable $today = null): ?string
    {
        if (!$this->dailyEnabled) {
            return null;
        }

        $target = $this->directory.'/moneymate-'.($today ?? new \DateTimeImmutable())->format('Y-m-d').'.db';
        if (is_file($target)) {
            return null;
        }

        $this->ensureDirectory();
        $lock = fopen($this->directory.'/.daily.lock', 'c');
        if (false === $lock || !flock($lock, \LOCK_EX | \LOCK_NB)) {
            return null;
        }

        try {
            if (is_file($target)) {
                return null;
            }
            $this->copyTo($target);
            $this->prune();

            return $target;
        } finally {
            flock($lock, \LOCK_UN);
            fclose($lock);
        }
    }

    /**
     * A fresh copy for a download; the caller deletes it after sending.
     */
    public function export(): string
    {
        $this->ensureDirectory();
        $target = $this->directory.'/.export-'.bin2hex(random_bytes(8)).'.db';
        $this->copyTo($target);

        return $target;
    }

    /**
     * @return array{count: int, last: ?\DateTimeImmutable}
     */
    public function dailyStatus(): array
    {
        $files = $this->dailyFiles();
        $last = $files ? filemtime(end($files)) : false;

        return [
            'count' => \count($files),
            'last' => false !== $last ? (new \DateTimeImmutable())->setTimestamp($last) : null,
        ];
    }

    private function copyTo(string $target): void
    {
        // write next to the target, then rename: a half-written file never looks like a backup
        $temp = $target.'.part';
        @unlink($temp);

        $connection = DriverManager::getConnection($this->connection->getParams(), $this->connection->getConfiguration());
        try {
            $connection->executeStatement('VACUUM INTO ?', [$temp]);
            chmod($temp, 0600);
            if (!rename($temp, $target)) {
                throw new \RuntimeException('Could not move the backup to '.$target);
            }
        } finally {
            $connection->close();
            @unlink($temp);
        }
    }

    private function prune(): void
    {
        $files = $this->dailyFiles();
        foreach (\array_slice($files, 0, max(0, \count($files) - self::KEEP_DAILY)) as $old) {
            unlink($old);
        }
    }

    /**
     * @return list<string> oldest first (the date in the name sorts)
     */
    private function dailyFiles(): array
    {
        $files = glob($this->directory.'/'.self::DAILY_GLOB) ?: [];
        sort($files);

        return $files;
    }

    private function ensureDirectory(): void
    {
        if (!is_dir($this->directory) && !mkdir($this->directory, 0700, true) && !is_dir($this->directory)) {
            throw new \RuntimeException('Could not create the backup folder '.$this->directory);
        }
    }
}
