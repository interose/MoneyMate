<?php

namespace App\Tests\Config;

use App\Config\SecurityType;
use PHPUnit\Framework\TestCase;

class SecurityTypeTest extends TestCase
{
    /**
     * @dataProvider names
     */
    public function testGuessFromTheBankName(string $name, SecurityType $expected): void
    {
        self::assertSame($expected, SecurityType::guess($name));
    }

    public static function names(): iterable
    {
        yield 'ETF by word' => ['ISHSIII-CORE MSCI EM IMI U.ETF', SecurityType::ETF];
        yield 'ETF by issuer' => ['Vanguard FTSE All-World', SecurityType::ETF];
        yield 'fund' => ['DWS Top Dividende Fonds LD', SecurityType::FUND];
        yield 'bond' => ['Bundesrep. Deutschland Anleihe v.2024', SecurityType::BOND];
        yield 'stock' => ['MICROSOFT CORP. DL-,00000625', SecurityType::STOCK];
        yield 'no partial words' => ['INVESTOR AB B', SecurityType::STOCK];
    }
}
