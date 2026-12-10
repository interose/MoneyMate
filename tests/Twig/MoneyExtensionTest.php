<?php

namespace App\Tests\Twig;

use App\Twig\MoneyExtension;
use PHPUnit\Framework\TestCase;

class MoneyExtensionTest extends TestCase
{
    public function testDecimalKeepsSignificantDigits(): void
    {
        $extension = new MoneyExtension();

        self::assertSame('12,5', $extension->decimal('12.500000'));
        self::assertSame('9', $extension->decimal('9.000000'));
        self::assertSame('98,40', $extension->decimal('98.4000', 2));
        self::assertSame('34,1234', $extension->decimal('34.1234', 2));
        self::assertSame('1.180,00', $extension->decimal('1180.0000', 2));
        self::assertSame('−0,5', $extension->decimal('-0.5'));
        self::assertSame('—', $extension->decimal(null));
    }

    public function testMoney(): void
    {
        self::assertSame('−84,37 €', (new MoneyExtension())->money(-8437));
    }
}
