<?php

namespace App;

use Symfony\Bundle\FrameworkBundle\Kernel\MicroKernelTrait;
use Symfony\Component\HttpKernel\Kernel as BaseKernel;

class Kernel extends BaseKernel
{
    use MicroKernelTrait;

    /**
     * Everything the app writes lives in MONEYMATE_DATA_DIR (in the Mac app
     * ~/Library/Application Support/MoneyMate, whose code is read-only); unset = var/.
     * The compiled container goes there too (build dir = cache dir): its paths are compiled in,
     * so it can't be prewarmed in the read-only app. Prod doesn't notice code changes: clear
     * <data dir>/cache when the app is updated or moved.
     */
    public function getCacheDir(): string
    {
        $dataDir = self::dataDir();

        return null === $dataDir ? parent::getCacheDir() : $dataDir.'/cache/'.$this->environment;
    }

    public function getLogDir(): string
    {
        $dataDir = self::dataDir();

        return null === $dataDir ? parent::getLogDir() : $dataDir.'/log';
    }

    /**
     * PHP's own default is UTC; times are shown and stored in the Mac's timezone instead.
     */
    public function boot(): void
    {
        if (null !== $timezone = self::timezone()) {
            date_default_timezone_set($timezone);
        }

        parent::boot();
    }

    /**
     * MONEYMATE_TIMEZONE if set, otherwise the Mac's (/etc/localtime links to …/zoneinfo/Europe/Berlin);
     * null keeps PHP's default.
     */
    public static function timezone(string $localtime = '/etc/localtime'): ?string
    {
        $candidates = [
            $_SERVER['MONEYMATE_TIMEZONE'] ?? $_ENV['MONEYMATE_TIMEZONE'] ?? getenv('MONEYMATE_TIMEZONE') ?: '',
            preg_match('~/zoneinfo/(.+)$~', (string) @readlink($localtime), $m) ? $m[1] : '',
        ];
        foreach ($candidates as $candidate) {
            if ('' !== $candidate && \in_array($candidate, \DateTimeZone::listIdentifiers(\DateTimeZone::ALL_WITH_BC), true)) {
                return $candidate;
            }
        }

        return null;
    }

    private static function dataDir(): ?string
    {
        // same order as Symfony's env lookup: web servers often pass it only to $_ENV / getenv()
        $dataDir = $_SERVER['MONEYMATE_DATA_DIR'] ?? $_ENV['MONEYMATE_DATA_DIR'] ?? getenv('MONEYMATE_DATA_DIR') ?: '';

        return '' === $dataDir ? null : rtrim($dataDir, '/');
    }

    /**
     * @return list<string> An array of allowed values for APP_ENV
     */
    private function getAllowedEnvs(): array
    {
        return ['prod', 'dev', 'test'];
    }
}
