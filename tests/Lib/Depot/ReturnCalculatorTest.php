<?php

namespace App\Tests\Lib\Depot;

use App\Config\SecurityTransactionType;
use App\Entity\SecurityTransaction;
use App\Lib\Depot\ReturnCalculator;
use PHPUnit\Framework\TestCase;

class ReturnCalculatorTest extends TestCase
{
    public function testIrrOfOneBuyHeldForAYear(): void
    {
        $irr = ReturnCalculator::irr([[$this->day('2025-12-10'), -100000], [$this->day('2026-12-10'), 110000]]);

        self::assertEqualsWithDelta(0.10, $irr, 1e-6);
    }

    public function testIrrWithASavingsPlanDividendsAndASale(): void
    {
        $flows = ReturnCalculator::cashFlows([
            $this->booking(SecurityTransactionType::BUY, '2024-12-10', 100000),
            $this->booking(SecurityTransactionType::BUY, '2025-12-10', 100000),
            $this->booking(SecurityTransactionType::DIVIDEND, '2026-12-10', 1000),
            $this->booking(SecurityTransactionType::BUY, '2025-06-01', 99999)->setIgnored(true),
        ], 230000, $this->day('2026-12-10'));

        self::assertCount(4, $flows, 'ignored bookings are left out');
        self::assertSame(-100000, $flows[0][1]);
        self::assertEqualsWithDelta(0.10, ReturnCalculator::irr($flows), 1e-6, '1.000 € a year apart, 2.310 € back after two years');
    }

    public function testNoIrrWithoutMoneyInAndOut(): void
    {
        self::assertNull(ReturnCalculator::irr([]));
        self::assertNull(ReturnCalculator::irr([[$this->day('2026-01-01'), 5000]]));
        self::assertNull(ReturnCalculator::irr([[$this->day('2026-01-01'), -5000]]));
    }

    public function testCompleteWhenTheBuysCoverTheCostBasis(): void
    {
        $buys = [$this->booking(SecurityTransactionType::BUY, '2024-01-01', 96000)];

        self::assertTrue(ReturnCalculator::isComplete($buys, 100000), '95 % are enough (fees, rounding)');
        self::assertFalse(ReturnCalculator::isComplete($buys, 120000));
        self::assertTrue(ReturnCalculator::isComplete($buys, null), 'no cost basis: any buy');
        self::assertFalse(ReturnCalculator::isComplete([$this->booking(SecurityTransactionType::DIVIDEND, '2024-01-01', 500)], null));
    }

    private function booking(SecurityTransactionType $type, string $date, int $amount): SecurityTransaction
    {
        return (new SecurityTransaction())->setType($type)->setDate($this->day($date))->setAmount($amount);
    }

    private function day(string $date): \DateTimeImmutable
    {
        return new \DateTimeImmutable($date);
    }
}
