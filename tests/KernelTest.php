<?php

namespace App\Tests;

use App\Kernel;
use PHPUnit\Framework\TestCase;

class KernelTest extends TestCase
{
    private mixed $saved;

    protected function setUp(): void
    {
        $this->saved = $_SERVER['MONEYMATE_DATA_DIR'] ?? null;
    }

    protected function tearDown(): void
    {
        if (null === $this->saved) {
            unset($_SERVER['MONEYMATE_DATA_DIR']);
        } else {
            $_SERVER['MONEYMATE_DATA_DIR'] = $this->saved;
        }
        unset($_ENV['MONEYMATE_DATA_DIR']);
        putenv('MONEYMATE_DATA_DIR');
    }

    public function testWithoutDataDirEverythingStaysInVar(): void
    {
        unset($_SERVER['MONEYMATE_DATA_DIR'], $_ENV['MONEYMATE_DATA_DIR']);
        putenv('MONEYMATE_DATA_DIR');
        $kernel = new Kernel('prod', false);
        $var = $kernel->getProjectDir().'/var';

        self::assertSame($var.'/cache/prod', $kernel->getCacheDir());
        self::assertSame($var.'/cache/prod', $kernel->getBuildDir());
        self::assertSame($var.'/log', $kernel->getLogDir());
    }

    public function testCacheBuildAndLogsFollowTheDataDir(): void
    {
        $_SERVER['MONEYMATE_DATA_DIR'] = '/Users/someone/Library/Application Support/MoneyMate/';
        $kernel = new Kernel('prod', false);

        self::assertSame('/Users/someone/Library/Application Support/MoneyMate/cache/prod', $kernel->getCacheDir());
        self::assertSame('/Users/someone/Library/Application Support/MoneyMate/log', $kernel->getLogDir());
        self::assertSame('/Users/someone/Library/Application Support/MoneyMate/cache/prod', $kernel->getBuildDir());
    }

    /**
     * A web server may pass the variable only to $_ENV or getenv(), not to $_SERVER.
     */
    public function testDataDirFromTheProcessEnvironment(): void
    {
        unset($_SERVER['MONEYMATE_DATA_DIR'], $_ENV['MONEYMATE_DATA_DIR']);
        putenv('MONEYMATE_DATA_DIR=/data/a');
        self::assertSame('/data/a/log', (new Kernel('prod', false))->getLogDir());

        putenv('MONEYMATE_DATA_DIR');
        $_ENV['MONEYMATE_DATA_DIR'] = '/data/b';
        self::assertSame('/data/b/log', (new Kernel('prod', false))->getLogDir());
    }

    public function testTimezoneComesFromTheMacUnlessSetExplicitly(): void
    {
        $saved = $_SERVER['MONEYMATE_TIMEZONE'] ?? null;
        $dir = sys_get_temp_dir().'/moneymate-tz-'.bin2hex(random_bytes(4));
        mkdir($dir);
        symlink('/var/db/timezone/zoneinfo/America/New_York', $dir.'/localtime');

        try {
            $_SERVER['MONEYMATE_TIMEZONE'] = 'Asia/Tokyo';
            self::assertSame('Asia/Tokyo', Kernel::timezone($dir.'/localtime'));

            $_SERVER['MONEYMATE_TIMEZONE'] = 'Not/AZone';
            self::assertSame('America/New_York', Kernel::timezone($dir.'/localtime'), 'an unknown name is ignored');

            unset($_SERVER['MONEYMATE_TIMEZONE']);
            self::assertSame('America/New_York', Kernel::timezone($dir.'/localtime'));
            self::assertNull(Kernel::timezone($dir.'/missing'), 'nothing found: PHP keeps its default');
        } finally {
            unlink($dir.'/localtime');
            rmdir($dir);
            if (null !== $saved) {
                $_SERVER['MONEYMATE_TIMEZONE'] = $saved;
            }
        }
    }

    public function testBootSetsTheTimezone(): void
    {
        $before = date_default_timezone_get();
        date_default_timezone_set('UTC');
        $kernel = new Kernel('test', false);

        try {
            $kernel->boot();
            self::assertSame('Europe/Berlin', date_default_timezone_get(), 'from MONEYMATE_TIMEZONE in phpunit.xml.dist');
        } finally {
            $kernel->shutdown();
            date_default_timezone_set($before);
        }
    }
}
