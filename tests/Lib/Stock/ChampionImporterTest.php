<?php

namespace App\Tests\Lib\Stock;

use App\Lib\Stock\ChampionImporter;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\TestCase;

class ChampionImporterTest extends TestCase
{
    /**
     * @dataProvider numberProvider
     */
    public function testParsesGermanNumbers(string $method, string $value, float $expected): void
    {
        $importer = new ChampionImporter($this->createMock(EntityManagerInterface::class));
        $parse = (new \ReflectionMethod($importer, $method))->getClosure($importer);

        self::assertSame($expected, $parse($value));
    }

    public static function numberProvider(): iterable
    {
        yield 'decimal comma' => ['parseFloat', '31,77', 31.77];
        yield 'thousands separator' => ['parseFloat', '1.180,00', 1180.0];
        yield 'big number' => ['parseFloat', '3.070,50', 3070.5];
        yield 'percentage' => ['parsePercentage', '12,29%', 12.29];
        yield 'zero percent' => ['parsePercentage', '0,00%', 0.0];
        yield 'surrounding spaces' => ['parseFloat', ' 83,00 ', 83.0];
    }
}
