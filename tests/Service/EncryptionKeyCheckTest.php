<?php

namespace App\Tests\Service;

use App\Service\EncryptionKeyCheck;
use App\Service\EncryptionKeyMismatchException;
use App\Service\EncryptionService;
use App\Tests\Support\AppWebTestCase;
use Doctrine\DBAL\Connection;

class EncryptionKeyCheckTest extends AppWebTestCase
{
    private Connection $connection;

    protected function setUp(): void
    {
        parent::setUp();
        $this->connection = $this->em->getConnection();
        $this->data->account();
        $this->em->flush();
    }

    public function testFirstUseStoresTheFingerprintOfAKeyThatDecryptsEverything(): void
    {
        $this->connection->delete('setting', ['name' => EncryptionKeyCheck::SETTING]);
        $crypto = static::getContainer()->get(EncryptionService::class);
        $crypto->reset();

        $crypto->encrypt('x');

        self::assertMatchesRegularExpression('~^[A-Za-z0-9+/]{43}=$~', $this->storedFingerprint());
    }

    public function testFirstUseRefusesAKeyThatDoesNotDecryptTheStoredCredentials(): void
    {
        $this->connection->delete('setting', ['name' => EncryptionKeyCheck::SETTING]);
        $this->connection->update('account', ['username' => $this->crypto('the-key', false)->encrypt('tester')], ['1' => 1]);

        try {
            $this->crypto('another-key')->decrypt('abc');
            self::fail('A wrong key was accepted.');
        } catch (EncryptionKeyMismatchException) {
        }

        self::assertFalse($this->storedFingerprint());
    }

    public function testAnotherKeyThanTheStoredOneIsRefusedForReadingAndWriting(): void
    {
        $this->connection->delete('setting', ['name' => EncryptionKeyCheck::SETTING]);
        $this->connection->insert('setting', ['name' => EncryptionKeyCheck::SETTING, 'value' => EncryptionKeyCheck::fingerprint('stored-key')]);

        foreach (['encrypt', 'decrypt'] as $method) {
            try {
                $this->crypto('another-key')->{$method}('abc');
                self::fail($method.' worked with a wrong key.');
            } catch (EncryptionKeyMismatchException $e) {
                self::assertStringNotContainsString('another-key', $e->getMessage());
            }
        }
    }

    public function testTheAppShowsAPageInsteadOfUsingAWrongKey(): void
    {
        $account = $this->data->account();
        $this->connection->update('setting', ['value' => EncryptionKeyCheck::fingerprint('stored-key')], ['name' => EncryptionKeyCheck::SETTING]);
        static::getContainer()->get(EncryptionService::class)->reset(); // as at the start of every request

        $this->client->request('GET', '/settings/account/'.$account->getId().'/edit?tab=credentials');

        self::assertResponseStatusCodeSame(503);
        self::assertSelectorTextContains('h1', "The encryption key doesn't match this database");
    }

    private function crypto(string $key, bool $checked = true): EncryptionService
    {
        return new EncryptionService($key, $checked ? new EncryptionKeyCheck($this->connection) : null);
    }

    private function storedFingerprint(): string|false
    {
        return $this->connection->fetchOne('SELECT value FROM setting WHERE name = ?', [EncryptionKeyCheck::SETTING]);
    }
}
