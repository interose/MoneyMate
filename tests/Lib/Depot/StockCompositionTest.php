<?php

namespace App\Tests\Lib\Depot;

use App\Config\AssetType;
use App\Entity\Asset;
use App\Lib\Depot\Country;
use App\Lib\Depot\StockComposition;
use PHPUnit\Framework\TestCase;

class StockCompositionTest extends TestCase
{
    public function testOnlyStocksAreGroupedAndMissingOnesAreUnknown(): void
    {
        $composition = StockComposition::build([
            $this->position('World ETF', 50000, 50, null, null, AssetType::ETF),
            $this->position('Nvidia', 20000, 20, 'US', 'Technology'),
            $this->position('Mystery', 15000, 15, null, null),
            $this->position('SAP', 10000, 10, 'DE', 'Technology'),
            $this->position('ASML', 5000, 5, 'NL', 'Technology'),
            $this->position('Worthless warrant', 0, 0, null, null),
        ]);

        self::assertSame(['United States' => 40.0, 'Germany' => 20.0, 'Netherlands' => 10.0, 'Unknown' => 30.0], $this->weights($composition['views']['country']));
        self::assertSame(['Technology' => 70.0, 'Unknown' => 30.0], $this->weights($composition['views']['sector']));
        self::assertSame(['USD' => 40.0, 'EUR' => 30.0, 'Unknown' => 30.0], $this->weights($composition['views']['currency']));
        self::assertSame([50.0, 50.0, 4, 1], [$composition['stockShare'], $composition['fundShare'], $composition['stocks'], $composition['funds']]);
        self::assertSame('Nvidia', $composition['largest']['asset']->getName());
    }

    public function testSmallGroupsBecomeOther(): void
    {
        $countries = ['US', 'DE', 'FR', 'NL', 'CH', 'DK', 'AU'];
        $positions = array_map(fn (string $c, int $i): array => $this->position($c, 1000 - $i * 100, 10, $c, null), $countries, array_keys($countries));

        $groups = StockComposition::build($positions)['views']['country'];

        self::assertCount(6, $groups);
        self::assertSame(['Other', 'other', 500 + 400], [$groups[5]['label'], $groups[5]['kind'], $groups[5]['value']]);
    }

    public function testWithoutStocks(): void
    {
        self::assertSame(['country' => [], 'sector' => [], 'currency' => []], StockComposition::build([])['views']);
    }

    public function testCountryNamesAndCurrencies(): void
    {
        self::assertSame(['US', 'HK', 'DK', null], array_map(Country::fromName(...), ['United States', 'Hong Kong', 'Denmark', 'Atlantis']));
        self::assertSame(['Hong Kong', 'Switzerland'], array_map(Country::name(...), ['HK', 'CH']));
        self::assertSame(['EUR', 'GBP', 'CHF', null], array_map(Country::currency(...), ['FR', 'GB', 'CH', 'AQ']));
    }

    private function position(string $name, int $value, float $weight, ?string $country, ?string $sector, AssetType $type = AssetType::STOCK): array
    {
        return ['asset' => (new Asset())->setName($name)->setType($type)->setCountry($country)->setSector($sector), 'value' => $value, 'weight' => $weight];
    }

    private function weights(array $groups): array
    {
        return array_map(static fn (float $w): float => round($w, 4), array_column($groups, 'weight', 'label'));
    }
}
