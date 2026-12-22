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
     * The build dir (compiled container) stays with the code, so the app can ship it ready-made.
     */
    public function getCacheDir(): string
    {
        $dataDir = self::dataDir();

        return null === $dataDir ? parent::getCacheDir() : $dataDir.'/cache/'.$this->environment;
    }

    public function getBuildDir(): string
    {
        return parent::getCacheDir();
    }

    public function getLogDir(): string
    {
        $dataDir = self::dataDir();

        return null === $dataDir ? parent::getLogDir() : $dataDir.'/log';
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
