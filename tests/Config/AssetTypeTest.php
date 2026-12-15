<?php

namespace App\Tests\Config;

use App\Config\AssetType;
use PHPUnit\Framework\TestCase;

class AssetTypeTest extends TestCase
{
    /**
     * @dataProvider names
     */
    public function testGuessFromTheBankName(string $name, AssetType $expected): void
    {
        self::assertSame($expected, AssetType::guess($name));
    }

    public static function names(): iterable
    {
        yield 'ETF by word' => ['ISHSIII-CORE MSCI EM IMI U.ETF', AssetType::ETF];
        yield 'ETF by issuer' => ['Vanguard FTSE All-World', AssetType::ETF];
        yield 'fund' => ['DWS Top Dividende Fonds LD', AssetType::FUND];
        yield 'bond' => ['Bundesrep. Deutschland Anleihe v.2024', AssetType::BOND];
        yield 'stock' => ['MICROSOFT CORP. DL-,00000625', AssetType::STOCK];
        yield 'no partial words' => ['INVESTOR AB B', AssetType::STOCK];
    }
}
