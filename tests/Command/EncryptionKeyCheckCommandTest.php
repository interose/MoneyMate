<?php

namespace App\Tests\Command;

use App\Service\EncryptionKeyCheck;
use App\Service\EncryptionService;
use App\Tests\Support\AppWebTestCase;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;

class EncryptionKeyCheckCommandTest extends AppWebTestCase
{
    public function testFirstRunStoresTheFingerprintThenTheKeyMatches(): void
    {
        $this->em->getConnection()->delete('setting', ['name' => EncryptionKeyCheck::SETTING]);

        $tester = $this->tester();
        self::assertSame(Command::SUCCESS, $tester->execute([]));
        self::assertStringContainsString('fingerprint is stored now', $tester->getDisplay());

        static::getContainer()->get(EncryptionService::class)->reset();
        self::assertSame(Command::SUCCESS, $tester->execute([]));
        self::assertStringContainsString('The key matches this database', $tester->getDisplay());
    }

    public function testAnotherKeyFails(): void
    {
        $this->em->getConnection()->update('setting', ['value' => EncryptionKeyCheck::fingerprint('stored-key')], ['name' => EncryptionKeyCheck::SETTING]);

        $tester = $this->tester();
        self::assertSame(Command::FAILURE, $tester->execute([]));
        self::assertStringContainsString('Nothing was changed', $tester->getDisplay());
    }

    private function tester(): CommandTester
    {
        static::getContainer()->get(EncryptionService::class)->reset();

        return new CommandTester((new Application(static::$kernel))->find('app:encryption-key:check'));
    }
}
