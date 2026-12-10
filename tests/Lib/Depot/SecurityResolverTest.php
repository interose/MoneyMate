<?php

namespace App\Tests\Lib\Depot;

use App\Lib\Depot\SecurityResolver;
use PHPUnit\Framework\TestCase;

class SecurityResolverTest extends TestCase
{
    public function testIsinCheckDigit(): void
    {
        foreach (['US5949181045', 'DE0008404005', 'IE00BK5BQT80', 'AU000000CUV3', 'US67066G1040'] as $isin) {
            self::assertTrue(SecurityResolver::isValidIsin($isin), $isin);
        }
        self::assertFalse(SecurityResolver::isValidIsin('US5949181046'), 'wrong check digit');
        self::assertFalse(SecurityResolver::isValidIsin('DE0200000000'), 'wrong check digit');
        self::assertFalse(SecurityResolver::isValidIsin('870747'));
    }

    public function testIsinGluedToTheLabelAndTheName(): void
    {
        self::assertSame(['IE00BYZK4552'], SecurityResolver::findIsins('WP.ABRECHNUNG 0430698640001Kauf ISINIE00BYZK4552ISHS IV.AUTO.+ROBOTIC.ETF'));
    }

    public function testFindIsinsSkipsIbansAndInvalidOnes(): void
    {
        self::assertSame(
            ['US5949181045', 'DE0008404005'],
            SecurityResolver::findIsins('Kauf us5949181045 und DE0008404005, IBAN DE02120300000000202051, Ref US5949181046'),
        );
    }
}
