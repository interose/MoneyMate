<?php

namespace App\Tests\Service;

use App\Service\EncryptionService;
use PHPUnit\Framework\TestCase;

class EncryptionServiceTest extends TestCase
{
    public function testRoundTripWithRandomIv(): void
    {
        $crypto = new EncryptionService('test-key');

        $first = $crypto->encrypt('geheim');
        $second = $crypto->encrypt('geheim');

        self::assertNotSame('geheim', $first);
        self::assertNotSame($first, $second, 'every encryption uses a new IV');
        self::assertSame('geheim', $crypto->decrypt($first));
        self::assertSame('geheim', $crypto->decrypt($second));
    }

    public function testNullStaysNull(): void
    {
        $crypto = new EncryptionService('test-key');

        self::assertNull($crypto->encrypt(null));
        self::assertNull($crypto->decrypt(null));
    }

    public function testAnotherKeyCannotDecrypt(): void
    {
        $cipher = (new EncryptionService('key-a'))->encrypt('geheim');

        self::assertNotSame('geheim', (new EncryptionService('key-b'))->decrypt($cipher));
    }
}
