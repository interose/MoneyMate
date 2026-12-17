<?php

namespace App\Tests\Lib\Market;

use App\Config\SubAccountUsage;
use App\Entity\Asset;
use App\Lib\Depot\AssetResolver;
use App\Lib\Depot\HoldingImporter;
use App\Lib\Manager\DepotManager;
use App\Lib\Market\PriceProvider;
use App\Lib\Market\PriceProviderException;
use App\Lib\Market\PriceUpdater;
use App\Repository\AssetPriceRepository;
use App\Repository\AssetRepository;
use App\Tests\Support\AppWebTestCase;
use App\Tests\Support\TestData;
use Psr\Log\NullLogger;

class PriceUpdaterTest extends AppWebTestCase
{
    public function testLooksUpTheTickerOnceLoadsHistoryAndThenOnlyTheLastDays(): void
    {
        $depot = $this->data->subAccount($this->data->account(), 'DE11120300000000000001', SubAccountUsage::DEPOT);
        static::getContainer()->get(HoldingImporter::class)->import([TestData::holding('US5949181045', '870747', 'Microsoft', 9, 452.30, 245.00)], $depot);
        $provider = new FakePriceProvider(['US5949181045' => 'MSF.DE', PriceUpdater::BENCHMARK_ISIN => 'EUNL.DE']);

        $stats = $this->updater($provider)->updateAll();

        self::assertSame(2, $stats['assets'], 'Microsoft and the benchmark');
        $msft = $this->em->getRepository(Asset::class)->findOneBy(['isin' => 'US5949181045']);
        self::assertSame('MSF.DE', $msft->getTicker());
        self::assertSame('EUR', $msft->getPriceCurrency());
        $stored = $this->em->getConnection()->fetchOne('SELECT price_currency FROM asset WHERE isin = ?', [PriceUpdater::BENCHMARK_ISIN]);
        self::assertSame('EUR', $stored, 'the currency of the last asset is saved too');
        self::assertCount(3, static::getContainer()->get(AssetPriceRepository::class)->getSeries($msft));
        $firstFrom = $provider->requests['MSF.DE'][0];
        self::assertSame((new \DateTimeImmutable('-7 days'))->format('Y-m-d'), $firstFrom->format('Y-m-d'), 'a week before the first snapshot');

        $this->updater($provider)->updateAll();

        self::assertSame(1, $provider->lookups['US5949181045'], 'the ticker is looked up once');
        self::assertSame(
            (new \DateTimeImmutable('-8 days'))->format('Y-m-d'),
            end($provider->requests['MSF.DE'])->format('Y-m-d'),
            'afterwards only from a week before the last stored close (yesterday)',
        );
    }

    public function testAPriceStoredDuringTradingHoursIsCorrectedByTheNextUpdate(): void
    {
        $depot = $this->data->subAccount($this->data->account(), 'DE11120300000000000001', SubAccountUsage::DEPOT);
        static::getContainer()->get(HoldingImporter::class)->import([TestData::holding('US5949181045', '870747', 'Microsoft', 9, 452.30, 245.00)], $depot);
        $provider = new FakePriceProvider(['US5949181045' => 'MSF.DE', PriceUpdater::BENCHMARK_ISIN => 'EUNL.DE']);
        $this->updater($provider)->updateAll();
        $this->updater($provider)->updateAll();
        $prices = static::getContainer()->get(AssetPriceRepository::class);
        $msft = $this->em->getRepository(Asset::class)->findOneBy(['isin' => 'US5949181045']);
        $today = (new \DateTimeImmutable('today'))->format('Y-m-d');
        $yesterday = (new \DateTimeImmutable('-1 day'))->format('Y-m-d');
        $prices->store($msft, [$yesterday => 90.0, $today => 91.0]); // both still from the middle of the day

        $stats = $this->updater($provider)->updateAll();

        $series = $prices->getSeries($msft);
        self::assertSame(102.0, $series[$yesterday]);
        self::assertSame(103.0, $series[$today]);
        self::assertCount(4, $series);
        self::assertSame(0, $stats['prices'], 'corrected days are not new');
    }

    public function testUnknownSymbolIsNotAskedForAgainWithinAWeek(): void
    {
        $depot = $this->data->subAccount($this->data->account(), 'DE11120300000000000001', SubAccountUsage::DEPOT);
        static::getContainer()->get(HoldingImporter::class)->import([TestData::holding('US5949181045', '870747', 'Microsoft', 9, 452.30, 245.00)], $depot);
        $provider = new FakePriceProvider([PriceUpdater::BENCHMARK_ISIN => 'EUNL.DE']);

        $stats = $this->updater($provider)->updateAll();
        $this->updater($provider)->updateAll();

        self::assertSame(['Microsoft'], $stats['unknown']);
        self::assertSame(1, $provider->lookups['US5949181045']);
    }

    public function testProfilesFillOnlyEmptyFieldsOfStocksOnce(): void
    {
        $depot = $this->data->subAccount($this->data->account(), 'DE11120300000000000001', SubAccountUsage::DEPOT);
        static::getContainer()->get(HoldingImporter::class)->import([
            TestData::holding('US5949181045', '870747', 'Microsoft', 9, 452.30, 245.00),
            TestData::holding('DE0008404005', '840400', 'Allianz', 5, 300.00, 245.00),
            TestData::holding('IE00BK5BQT80', 'A2PKXG', 'Vanguard FTSE All-World UCITS ETF', 5, 100.00, 90.00),
        ], $depot);
        $assets = $this->em->getRepository(Asset::class);
        $assets->findOneBy(['isin' => 'DE0008404005'])->setSector('By hand');
        $this->em->flush();
        $provider = new FakePriceProvider(['US5949181045' => 'MSF.DE', 'DE0008404005' => 'ALV.DE', 'IE00BK5BQT80' => 'VWCE.DE', PriceUpdater::BENCHMARK_ISIN => 'EUNL.DE']);
        $provider->profiles = ['MSF.DE' => null, 'ALV.DE' => ['country' => 'DE', 'sector' => 'Financial Services']];

        $this->updater($provider)->updateAll();
        $this->updater($provider)->updateAll();

        self::assertEqualsCanonicalizing(['MSF.DE', 'ALV.DE'], $provider->profileRequests, 'stocks only, each once');
        self::assertSame('DE', $assets->findOneBy(['isin' => 'DE0008404005'])->getCountry());
        self::assertSame('By hand', $assets->findOneBy(['isin' => 'DE0008404005'])->getSector());
        self::assertNull($assets->findOneBy(['isin' => 'US5949181045'])->getCountry());
    }

    public function testRefusedProfilesDontFailTheRun(): void
    {
        $depot = $this->data->subAccount($this->data->account(), 'DE11120300000000000001', SubAccountUsage::DEPOT);
        static::getContainer()->get(HoldingImporter::class)->import([TestData::holding('US5949181045', '870747', 'Microsoft', 9, 452.30, 245.00)], $depot);
        $provider = new FakePriceProvider(['US5949181045' => 'MSF.DE', PriceUpdater::BENCHMARK_ISIN => 'EUNL.DE']);
        $provider->profilesRefused = true;

        $stats = $this->updater($provider)->updateAll();

        self::assertSame(2, $stats['assets']);
        self::assertSame([], $stats['failed']);
        self::assertNull($this->em->getRepository(Asset::class)->findOneBy(['isin' => 'US5949181045'])->getProfileCheckedAt(), 'asked again next time');
    }

    public function testBenchmarkMovesToTheEuroListing(): void
    {
        $world = static::getContainer()->get(AssetResolver::class)->resolve(PriceUpdater::BENCHMARK_ISIN, PriceUpdater::BENCHMARK_NAME)
            ->setTicker('IWDA.L')->setPriceCurrency('USD');
        $this->em->flush();
        $prices = static::getContainer()->get(AssetPriceRepository::class);
        $prices->store($world, ['2020-01-02' => 60.0]);

        $this->updater(new FakePriceProvider([]))->updateAll();

        $world = $this->reload($world);
        self::assertSame(['EUNL.DE', 'EUR'], [$world->getTicker(), $world->getPriceCurrency()]);
        self::assertArrayNotHasKey('2020-01-02', $prices->getSeries($world), 'no dollar prices left');
    }

    private function updater(PriceProvider $provider): PriceUpdater
    {
        $c = static::getContainer();

        return new PriceUpdater($provider, $c->get(AssetRepository::class), $c->get(AssetPriceRepository::class),
            $c->get(AssetResolver::class), $c->get(DepotManager::class), $this->em, new NullLogger());
    }
}

/**
 * Three closes up to yesterday, then one for today; records what was asked.
 */
final class FakePriceProvider implements PriceProvider
{
    public array $lookups = [];
    public array $requests = [];
    public array $profiles = [];
    public array $profileRequests = [];
    public bool $profilesRefused = false;

    public function __construct(private readonly array $symbols)
    {
    }

    public function findSymbol(string $isin): ?array
    {
        $this->lookups[$isin] = ($this->lookups[$isin] ?? 0) + 1;

        return isset($this->symbols[$isin]) ? ['symbol' => $this->symbols[$isin], 'exchange' => 'GER'] : null;
    }

    public function profile(string $symbol): ?array
    {
        $this->profileRequests[] = $symbol;
        if ($this->profilesRefused) {
            throw new PriceProviderException('refused', 429);
        }

        return $this->profiles[$symbol] ?? null;
    }

    public function history(string $symbol, \DateTimeImmutable $from): array
    {
        $this->requests[$symbol][] = $from;
        $closes = [];
        foreach (['-3 days', '-2 days', '-1 day', 'today'] as $i => $day) {
            $date = new \DateTimeImmutable($day);
            if ($date >= $from->setTime(0, 0) && ('today' !== $day || count($this->requests[$symbol]) > 1)) {
                $closes[$date->format('Y-m-d')] = 100.0 + $i;
            }
        }

        return ['currency' => 'EUR', 'closes' => $closes];
    }
}
