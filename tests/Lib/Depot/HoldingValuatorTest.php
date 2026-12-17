<?php

namespace App\Tests\Lib\Depot;

use App\Config\AssetType;
use App\Entity\Asset;
use App\Entity\HoldingSnapshot;
use App\Lib\Depot\HoldingValuator;
use PHPUnit\Framework\TestCase;

class HoldingValuatorTest extends TestCase
{
    public function testEuroCloseAfterTheListing(): void
    {
        self::assertSame(33660, $this->value('EUR', '2026-12-11', 112.20, null), '3 pcs × 112,20 €');
    }

    public function testOldOrSameDayCloseKeepsTheBankValue(): void
    {
        self::assertNull($this->value('EUR', '2026-12-10', 112.20, 112.20));
        self::assertNull($this->value('EUR', '2026-12-09', 112.20, null));
    }

    public function testOtherCurrencyMovesTheBankValueByThePriceChange(): void
    {
        self::assertSame(33000, $this->value('USD', '2026-12-11', 121.0, 110.0), '300 € × 121 / 110');
        self::assertSame(33000, $this->value(null, '2026-12-11', 121.0, 110.0), 'unknown currency is not taken for EUR');
    }

    public function testOtherCurrencyWithoutACloseOnTheListingDayKeepsTheBankValue(): void
    {
        self::assertNull($this->value('USD', '2026-12-11', 121.0, null));
    }

    public function testBondsAreQuotedInPercent(): void
    {
        self::assertSame(30300, $this->value('EUR', '2026-12-11', 101.0, 100.0, AssetType::BOND));
    }

    private function value(?string $currency, string $day, float $close, ?float $onListingDay, AssetType $type = AssetType::STOCK): ?int
    {
        $snapshot = (new HoldingSnapshot())
            ->setAsset((new Asset())->setType($type)->setPriceCurrency($currency))
            ->setDate(new \DateTimeImmutable('2026-12-10'))->setQuantity('3.000000')->setPrice('100.0000')->setValue(30000);

        return HoldingValuator::value($snapshot, new \DateTimeImmutable($day), $close, $onListingDay);
    }
}
