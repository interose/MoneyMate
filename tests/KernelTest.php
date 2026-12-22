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

    public function testBootSetsTheTimezone(): void
    {
        $before = date_default_timezone_get();
        date_default_timezone_set('UTC');
        $kernel = new Kernel('test', true); // debug: reuses the container make test built, a second one costs over 128 MB

        try {
            $kernel->boot();
            self::assertSame('Europe/Berlin', date_default_timezone_get());
        } finally {
            $kernel->shutdown();
            date_default_timezone_set($before);
        }
    }
}
