<?php

namespace App\Tests\Controller;

use App\Config\AssetTransactionType;
use App\Config\AssetType;
use App\Config\SubAccountUsage;
use App\Entity\Asset;
use App\Entity\AssetTransaction;
use App\Entity\HoldingSnapshot;
use App\Entity\SplitTransaction;
use App\Entity\StockChampion;
use App\Lib\Depot\AssetResolver;
use App\Lib\Depot\BookingMatcher;
use App\Lib\Depot\HoldingImporter;
use App\Lib\Market\PriceUpdater;
use App\Repository\AssetPriceRepository;
use App\Tests\Support\AppWebTestCase;
use App\Tests\Support\TestData;
use Fhp\Model\StatementOfAccount\Transaction as FhpTransaction;

/**
 * The Depot page and the holdings fetch. The bank listing is put into the session the way
 * the TAN poll leaves it, so no bank is contacted.
 */
class DepotControllerTest extends AppWebTestCase
{
    public function testDepotWithoutFetchShowsHowToStart(): void
    {
        $depot = $this->depot();

        $this->client->request('GET', '/depot/?account='.$depot->getId());

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('main h1', 'Depot');
        self::assertSelectorTextContains('turbo-frame#depot-content', 'No holdings fetched yet');
        self::assertSelectorExists('a[href="/depot/'.$depot->getId().'/fetch"]');
    }

    public function testLatestSnapshotIsListedWithGainWeightAndChampion(): void
    {
        $depot = $this->depot();
        $this->em->persist((new StockChampion())->setName('Microsoft')->setWkn('870747')->setIndustry('Software')
            ->setGeoPak10(22.14)->setProfitConsistency(96)->setLossRatio(2.08)->setDividendYield(0.6)
            ->setSharePrice(452.3)->setGd200(423.0)->setTrend('Aufwärtstrend')->setComment('Kaufen'));
        $importer = static::getContainer()->get(HoldingImporter::class);
        $importer->import([TestData::holding('US5949181045', '870747', 'Microsoft', 9, 430.00, 245.00)], $depot, new \DateTimeImmutable('-1 day'));
        $importer->import([
            TestData::holding('US5949181045', '870747', 'Microsoft', 9, 452.30, 245.00),
            TestData::holding('IE00BK5BQT80', 'A2PKXG', 'Vanguard FTSE All-World UCITS ETF', 162.5, 132.86, null, value: 21589.75),
        ], $depot);

        $crawler = $this->client->request('GET', '/depot/?account='.$depot->getId());

        self::assertResponseIsSuccessful();
        $rows = $crawler->filter('table.mm-table tbody tr');
        self::assertCount(2, $rows);
        self::assertStringContainsString('Vanguard', $rows->eq(0)->text(), 'largest position first');
        self::assertStringContainsString('162,5 pcs · ETF', $rows->eq(0)->text());
        self::assertStringContainsString('+1.865,70 €', $rows->eq(1)->text(), 'gain = value − quantity × acquisition price');
        self::assertStringContainsString('Kaufen', $rows->eq(1)->text());
        self::assertSelectorTextContains('main', '25.660,45 €');
        self::assertSelectorTextContains('main', '1 without acquisition price');
        self::assertStringContainsString('84,1 %', $rows->eq(0)->text(), 'weight');
        self::assertSelectorNotExists('[data-controller="depot-chart"]', 'the value chart is gone');
        $composition = $crawler->filter('section[aria-labelledby="comp-h"]');
        self::assertStringContainsString('Unknown', $composition->filter('[data-panel="country"] li')->eq(0)->text());
        self::assertSame('/depot/'.$depot->getId().'/position/US5949181045/edit', $composition->filter('[data-panel="country"] a')->attr('href'));
        self::assertStringContainsString('Stocks only (15,9 % of the depot) · ETFs and funds (84,1 %)', $composition->text());
        self::assertStringNotContainsString('Vanguard', $composition->text());
    }

    public function testRecognizedBookingsFeedInvestedAndDividends(): void
    {
        $depot = $this->depot();
        $giro = $this->data->subAccount($this->data->account('Giro bank'), 'DE11120300000000000077');
        $this->data->setMain($giro);
        static::getContainer()->get(HoldingImporter::class)->import([TestData::holding('US5949181045', '870747', 'Microsoft', 9, 452.30, 245.00)], $depot);
        $this->data->transaction($giro, 'Wertpapierkauf', 220500, date: new \DateTime('2023-03-14'), description: 'US5949181045 STK 9');
        $this->data->transaction($giro, 'Ertragsgutschrift', 641, date: new \DateTime('-1 month'), creditDebit: 'credit', description: 'WKN 870747 Dividende');
        static::getContainer()->get(BookingMatcher::class)->match($depot);

        $crawler = $this->client->request('GET', '/depot/?account='.$depot->getId());

        self::assertResponseIsSuccessful();
        $bookings = $crawler->filter('section[aria-labelledby="bookings-h"]')->text();
        self::assertStringContainsString('+6,41 €', $bookings);
        self::assertStringContainsString('−2.205,00 €', $bookings);
        self::assertStringContainsString('the main account', $bookings);
        self::assertStringNotContainsString('pcs', $bookings, 'pieces are only on the bookings page');
        self::assertStringNotContainsString('Wertpapierkauf', $bookings, 'so is the bank booking');
        self::assertStringContainsString('6,41 €', $crawler->filter('table.mm-table tbody tr')->text(), 'dividend per year of the position');
    }

    public function testPositionsAreSortable(): void
    {
        $depot = $this->depot();
        $giro = $this->data->subAccount($this->data->account('Giro bank'), 'DE11120300000000000077');
        $this->data->setMain($giro);
        static::getContainer()->get(HoldingImporter::class)->import([
            TestData::holding('US5949181045', '870747', 'Microsoft', 10, 450.00, 400.00), // value 4.500, gain +500
            TestData::holding('DE0008404005', '840400', 'Allianz', 10, 300.00, 320.00), // value 3.000, gain −200
            TestData::holding('IE00BK5BQT80', 'A2PKXG', 'Vanguard FTSE All-World UCITS ETF', 50, 120.00, null, value: 6000.00), // no gain
        ], $depot);
        $this->data->transaction($giro, 'Dividende', 1540, date: new \DateTime('-2 months'), creditDebit: 'credit', description: 'Dividende DE0008404005');
        $this->data->transaction($giro, 'Dividende', 641, date: new \DateTime('-2 months'), creditDebit: 'credit', description: 'Dividende US5949181045');
        static::getContainer()->get(BookingMatcher::class)->match($depot);

        $byValue = ['Vanguard', 'Microsoft', 'Allianz'];
        foreach ([
            '' => $byValue,
            '&sort=value&dir=asc' => ['Allianz', 'Microsoft', 'Vanguard'],
            '&sort=gain&dir=asc' => ['Allianz', 'Microsoft', 'Vanguard'],
            '&sort=gain&dir=desc' => ['Microsoft', 'Allianz', 'Vanguard'],
            '&sort=dividend&dir=desc' => ['Allianz', 'Microsoft', 'Vanguard'],
            '&sort=dividend&dir=asc' => ['Microsoft', 'Allianz', 'Vanguard'],
            '&sort=name&dir=asc' => ['Allianz', 'Microsoft', 'Vanguard'],
            '&sort=irr&dir=asc' => $byValue, // nobody has one: stays by value
            '&sort=password&dir=asc' => $byValue,
            '&sort=value&dir=sideways' => $byValue,
        ] as $query => $expected) {
            $crawler = $this->client->request('GET', '/depot/?account='.$depot->getId().$query);
            self::assertResponseIsSuccessful();
            self::assertSame($expected, $crawler->filter('table.mm-table tbody a[href*="/position/"]')->each(static fn ($a) => explode(' ', $a->text())[0]), $query);
        }

        $crawler = $this->client->request('GET', '/depot/?account='.$depot->getId().'&sort=gain&dir=asc');
        $active = $crawler->filter('table.mm-table th[aria-sort="ascending"]');
        self::assertCount(1, $active);
        self::assertStringContainsString('Gain', $active->text());
        self::assertSame('/depot/?account='.$depot->getId().'&sort=gain&dir=desc', $active->filter('a')->attr('href'), 'keeps the depot, turns the direction');
    }

    public function testDepotSettingsOfferTheClearingAccount(): void
    {
        $depot = $this->depot();
        $giro = $this->data->subAccount($this->data->account('Giro bank'), 'DE11120300000000000077');

        $crawler = $this->client->request('GET', '/settings/subaccount/'.$depot->getId().'/edit');
        $form = $crawler->selectButton('Save')->form();
        $form['sub_account[clearingAccount]']->select((string) $giro->getId());
        $this->client->submit($form);

        self::assertResponseRedirects('/settings/account/');
        self::assertSame($giro->getId(), $this->reload($depot)->getClearingAccount()?->getId());

        $this->client->request('GET', '/settings/account/');
        self::assertSelectorTextContains('main', 'Clearing · ');
    }

    public function testFetchedListingIsStoredAndRedirectsToTheDepot(): void
    {
        $account = $this->data->account();
        $depot = $this->data->subAccount($account, 'DE11120300000000000001', SubAccountUsage::DEPOT);
        $this->withSession(['fints_result_statementsofholding_'.$account->getId() => [
            TestData::holding('US5949181045', '870747', 'Microsoft', 9, 452.30, 245.00),
        ]]);

        $this->client->request('GET', '/depot/'.$depot->getId().'/fetch', [], [], ['HTTP_TURBO_FRAME' => 'depot-content', 'HTTP_TURBO_FRAME_REDIRECT' => '1']);

        self::assertResponseStatusCodeSame(204);
        self::assertStringEndsWith('/depot/?account='.$depot->getId(), $this->client->getResponse()->headers->get('Turbo-Location'));
        self::assertCount(1, $this->em->getRepository(HoldingSnapshot::class)->findBy(['subAccount' => $depot]));
        self::assertNotNull($this->reload($account)->getLastFetchedAt());
    }

    public function testFetchAlsoImportsTheClearingAccountAndRecognizesItsBookings(): void
    {
        $depotBank = $this->data->account('Depot bank');
        $depot = $this->data->subAccount($depotBank, 'DE11120300000000000001', SubAccountUsage::DEPOT);
        $clearing = $this->data->subAccount($depotBank, 'DE11120300000000000002');
        $this->data->setMain($this->data->subAccount($this->data->account('Main bank'), 'DE11120300000000000099'));
        $depot->setClearingAccount($clearing);
        $this->em->flush();

        $buy = (new FhpTransaction())
            ->setName('Wertpapierkauf')->setAmount(2205.0)->setCreditDebit(FhpTransaction::CD_DEBIT)->setBooked(true)
            ->setBookingDate(new \DateTime())->setValutaDate(new \DateTime())->setBookingText('WERTPAPIERE')
            ->setDescription1('MICROSOFT CORP US5949181045 STK 9')->setDescription2('')
            ->setBankCode('12030000')->setAccountNumber('DE11120300000000000002')->setStructuredDescription([]);
        $this->withSession([
            'fints_result_statementsofholding_'.$depotBank->getId() => [TestData::holding('US5949181045', '870747', 'Microsoft', 9, 452.30, 245.00)],
            'fints_result_statementsofaccount_'.$depotBank->getId() => [$buy],
        ]);

        $this->client->request('GET', '/depot/'.$depot->getId().'/fetch', [], [], ['HTTP_TURBO_FRAME' => 'depot-content', 'HTTP_TURBO_FRAME_REDIRECT' => '1']);

        self::assertResponseStatusCodeSame(204);
        $bookings = $this->em->getRepository(AssetTransaction::class)->findBy(['depot' => $depot]);
        self::assertCount(1, $bookings);
        self::assertSame(220500, $bookings[0]->getAmount());
        self::assertSame($clearing->getId(), $bookings[0]->getTransaction()->getSubAccount()->getId());
    }

    public function testPositionPageWithCompleteBookingsShowsTheReturn(): void
    {
        $depot = $this->depot();
        $giro = $this->data->subAccount($this->data->account('Giro bank'), 'DE11120300000000000077');
        $this->data->setMain($giro);
        static::getContainer()->get(HoldingImporter::class)->import([TestData::holding('US5949181045', '870747', 'Microsoft', 9, 452.30, 245.00)], $depot);
        $this->data->transaction($giro, 'Wertpapierkauf', 220500, date: new \DateTime('-3 years'), description: 'US5949181045 STK 9');
        $this->data->transaction($giro, 'Ertragsgutschrift', 641, date: new \DateTime('-1 month'), creditDebit: 'credit', description: 'US5949181045 Dividende');
        static::getContainer()->get(BookingMatcher::class)->match($depot);

        $crawler = $this->client->request('GET', '/depot/'.$depot->getId().'/position/US5949181045');

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('main h1', 'Microsoft');
        self::assertSelectorTextContains('main', '+1.865,70 €');
        self::assertSelectorTextContains('main', '6,41 €');
        self::assertSelectorTextContains('main', '+1.872,11 €', 'total return: value + dividends − buys');
        self::assertMatchesRegularExpression('/\+2[0-9],[0-9] %/', $crawler->filter('main')->text(), 'IRR around 22 % p.a.');
        self::assertCount(2, $crawler->filter('section[aria-labelledby="bk-h"] a[aria-label="Edit booking"]'));

        $crawler = $this->client->request('GET', '/depot/?account='.$depot->getId());
        self::assertSelectorExists('a[href="/depot/'.$depot->getId().'/position/US5949181045"]');
    }

    public function testPositionWithIncompleteBookingsExplainsTheMissingReturn(): void
    {
        $depot = $this->depot();
        $giro = $this->data->subAccount($this->data->account('Giro bank'), 'DE11120300000000000077');
        $this->data->setMain($giro);
        static::getContainer()->get(HoldingImporter::class)->import([TestData::holding('US5949181045', '870747', 'Microsoft', 9, 452.30, 245.00)], $depot);
        $this->data->transaction($giro, 'Wertpapierkauf', 50000, date: new \DateTime('-6 months'), description: 'US5949181045 STK 2');
        static::getContainer()->get(BookingMatcher::class)->match($depot);

        $this->client->request('GET', '/depot/'.$depot->getId().'/position/US5949181045');

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('main', 'bookings incomplete');
        self::assertSelectorTextContains('[role="status"]', 'don’t cover the cost basis');
    }

    public function testDividendForecastProjectsLastYearsPaymentsOfHeldPositions(): void
    {
        $depot = $this->depot();
        $giro = $this->data->subAccount($this->data->account('Giro bank'), 'DE11120300000000000077');
        $this->data->setMain($giro);
        static::getContainer()->get(HoldingImporter::class)->import([TestData::holding('US5949181045', '870747', 'Microsoft', 9, 452.30, 245.00)], $depot);
        $this->data->transaction($giro, 'Dividende', 641, date: new \DateTime('-2 months'), creditDebit: 'credit', description: 'Dividende US5949181045');
        $this->data->transaction($giro, 'Dividende', 1840, date: new \DateTime('-3 months'), creditDebit: 'credit', description: 'Dividende DE0008404005 ALLIANZ');
        $this->data->transaction($giro, 'Dividende', 500, date: new \DateTime('-14 months'), creditDebit: 'credit', description: 'Dividende US5949181045');
        static::getContainer()->get(BookingMatcher::class)->match($depot);

        $crawler = $this->client->request('GET', '/depot/?account='.$depot->getId());

        $card = $crawler->filter('section[aria-labelledby="div-h"]')->text();
        self::assertStringContainsString('6,41 €', $card, 'Microsoft is held: its payment comes again');
        self::assertStringNotContainsString('18,40', $card, 'Allianz was sold (not in the depot listing)');
        self::assertSelectorTextContains('main', '≈ 0,53 € a month', 'payments older than 12 months are not projected');
        self::assertStringContainsString('yield on cost 0,29 %', $card, '6,41 € of 2.205 €');
    }

    public function testDividendsPerYearLeaveOutIgnoredBookings(): void
    {
        $depot = $this->depot();
        static::getContainer()->get(HoldingImporter::class)->import([TestData::holding('US5949181045', '870747', 'Microsoft', 9, 452.30, 245.00)], $depot);
        $msft = $this->em->getRepository(Asset::class)->findOneBy(['isin' => 'US5949181045']);
        $year = (int) date('Y');
        foreach ([[$year - 2, 1000, false], [$year - 2, 2000, false], [$year - 2, 50000, true], [$year, 4000, false]] as [$y, $amount, $ignored]) {
            $this->em->persist((new AssetTransaction())->setDepot($depot)->setAsset($msft)->setType(AssetTransactionType::DIVIDEND)
                ->setDate(new \DateTimeImmutable($y.'-01-01'))->setAmount($amount)->setIgnored($ignored));
        }
        $this->em->flush();

        $crawler = $this->client->request('GET', '/depot/?account='.$depot->getId());

        self::assertSame(
            ['30 '.($year - 2), '0 '.($year - 1), '40 '.$year, '40 '.($year + 1).'e'],
            $crawler->filter('section[aria-labelledby="div-h"] ol li')->each(static fn ($li): string => $li->filter('span')->first()->text().' '.$li->filter('span')->last()->text()),
        );
    }

    public function testDividendsCoverPartOfTheSpending(): void
    {
        $depot = $this->depot();
        static::getContainer()->get(HoldingImporter::class)->import([TestData::holding('US5949181045', '870747', 'Microsoft', 9, 452.30, 245.00)], $depot);
        $msft = $this->em->getRepository(Asset::class)->findOneBy(['isin' => 'US5949181045']);
        $this->em->persist((new AssetTransaction())->setDepot($depot)->setAsset($msft)->setType(AssetTransactionType::DIVIDEND)
            ->setDate(new \DateTimeImmutable('-1 month'))->setAmount(120000)); // 100 € a month
        $giro = $this->data->subAccount($this->data->account('Giro bank'), 'DE11120300000000000077');
        $this->data->setMain($giro);
        $url = '/depot/?account='.$depot->getId();
        $tile = fn (): string => $this->client->request('GET', $url)->filterXPath('//span[text()="Dividends cover"]/..')->text();

        self::assertStringContainsString('— no spending on the main account', $tile());

        $month = new \DateTime('first day of last month');
        $this->data->transaction($giro, 'Internet', 4000, $this->data->category('Internet', $this->data->group('Internet')), $month);
        $this->data->transaction($giro, 'Power', 9000, $this->data->category('Power', $this->data->group('Electricity')), $month);
        $this->data->transaction($giro, 'Rent', 87000, $this->data->category('Rent', $this->data->group('Housing')), $month);
        $this->data->transaction($giro, 'Now', 99900, null, new \DateTime('first day of this month')); // the running month is left out

        $text = $tile();
        self::assertStringContainsString('10,0 %', $text);
        self::assertStringContainsString('1.000,00 € a month', $text);
        self::assertStringContainsString('≈ Electricity (Ø 90,00 €)', $text, 'the biggest group that fits into 100 €');

        $giro = $this->reload($giro);
        $pension = $this->data->category('Pension', $this->data->group('Later'))->setSavings(true);
        $this->data->transaction($giro, 'Pension', 50000, $pension, $month);
        $split = $this->data->transaction($giro, 'Both', 40000, null, $month);
        $this->em->persist((new SplitTransaction())->setTransaction($split)->setCategory($pension)->setDescription('')->setAmount(40000));
        $this->em->flush();

        self::assertStringContainsString('1.000,00 € a month, savings left out', $tile(), 'money put aside is no spending');
    }

    public function testOverviewShowsTheDepotValue(): void
    {
        $depot = $this->depot();
        $importer = static::getContainer()->get(HoldingImporter::class);
        $importer->import([TestData::holding('US5949181045', '870747', 'Microsoft', 9, 440.00, 245.00)], $depot, new \DateTimeImmutable('-1 day'));
        $importer->import([TestData::holding('US5949181045', '870747', 'Microsoft', 9, 452.30, 245.00)], $depot);

        $this->client->request('GET', '/');

        self::assertSelectorTextContains('main a[href="/depot/"]', '4.070,70 €');
        self::assertSelectorTextContains('main a[href="/depot/"]', '+110,70 €');
    }

    public function testNewerClosesReplaceTheBankValueEverywhere(): void
    {
        $depot = $this->depot();
        $listing = new \DateTimeImmutable('-3 days midnight');
        $importer = static::getContainer()->get(HoldingImporter::class);
        $holdings = [
            TestData::holding('DE0008404005', '840400', 'Allianz', 10, 300.00, 250.00), // EUR close
            TestData::holding('US5949181045', '870747', 'Microsoft', 10, 400.00, 350.00), // USD close, +10 %
            TestData::holding('IE00BK5BQT80', 'A2PKXG', 'Vanguard ETF', 10, 100.00, 100.00), // no price
        ];
        $importer->import($holdings, $depot, $listing->modify('-1 day'));
        $importer->import($holdings, $depot, $listing);
        $url = '/depot/?account='.$depot->getId();

        $this->client->request('GET', $url);
        self::assertSelectorTextContains('main header', 'bank listing '.$listing->format('d.m.Y'));

        $prices = static::getContainer()->get(AssetPriceRepository::class);
        $assets = $this->em->getRepository(Asset::class);
        $allianz = $assets->findOneBy(['isin' => 'DE0008404005'])->setPriceCurrency('EUR');
        $msft = $assets->findOneBy(['isin' => 'US5949181045'])->setPriceCurrency('USD');
        $this->em->flush();
        $yesterday = new \DateTimeImmutable('-1 day');
        $prices->store($allianz, [$yesterday->format('Y-m-d') => 310.0]);
        $prices->store($msft, [$listing->format('Y-m-d') => 420.0, $yesterday->format('Y-m-d') => 462.0]);

        $crawler = $this->client->request('GET', $url);
        self::assertSelectorTextContains('main header', 'prices '.$yesterday->format('d.m.Y'));
        self::assertSelectorTextContains('main', '8.500,00 €', '3.100 + 4.400 + 1.000');
        self::assertSelectorTextContains('main', '+500,00 € since '.$listing->format('d.m.'), 'compared with the last listing');
        self::assertSelectorTextContains('main', '1 position has no newer usable price');
        $row = $crawler->filter('table.mm-table tbody tr')->eq(0)->text();
        self::assertStringContainsString('4.400,00 €', $row);
        self::assertStringContainsString('+900,00 €', $row, 'the gain follows the value');

        $this->client->request('GET', '/');
        self::assertSelectorTextContains('main a[href="/depot/"]', '8.500,00 €');
        self::assertSelectorTextContains('main a[href="/depot/"]', '+500,00 €');

        $this->client->request('GET', '/depot/'.$depot->getId().'/position/US5949181045');
        self::assertSelectorTextContains('main', '4.400,00 €');
        self::assertSelectorTextContains('main', 'close of '.$yesterday->format('d.m.Y'));
    }

    public function testPositionPageShowsPricesAndTheBenchmarkComparison(): void
    {
        $depot = $this->depot();
        $giro = $this->data->subAccount($this->data->account('Giro bank'), 'DE11120300000000000077');
        $this->data->setMain($giro);
        static::getContainer()->get(HoldingImporter::class)->import([TestData::holding('US5949181045', '870747', 'Microsoft', 10, 450.00, 200.00)], $depot);
        $this->data->transaction($giro, 'Wertpapierkauf', 200000, date: new \DateTime('-200 days'), description: 'US5949181045 STK 10');
        static::getContainer()->get(BookingMatcher::class)->match($depot);
        $prices = static::getContainer()->get(AssetPriceRepository::class);
        $msft = $this->em->getRepository(Asset::class)->findOneBy(['isin' => 'US5949181045'])->setTicker('MSF.DE')->setPriceCurrency('EUR');
        $world = static::getContainer()->get(AssetResolver::class)->resolve(PriceUpdater::BENCHMARK_ISIN, PriceUpdater::BENCHMARK_NAME);
        $this->em->flush();
        $prices->store($msft, [(new \DateTimeImmutable('-201 days'))->format('Y-m-d') => 199.0, (new \DateTimeImmutable('-1 day'))->format('Y-m-d') => 450.0]);
        $prices->store($world, [(new \DateTimeImmutable('-202 days'))->format('Y-m-d') => 100.0, (new \DateTimeImmutable('-1 day'))->format('Y-m-d') => 110.0]);

        $crawler = $this->client->request('GET', '/depot/'.$depot->getId().'/position/US5949181045');

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('#value-h', 'Price');
        $markers = json_decode($crawler->filter('[data-controller="depot-chart"]')->attr('data-depot-chart-markers-value'), true);
        self::assertCount(1, $markers);
        self::assertEquals(200.0, $markers[0]['value'], 'booked price: 2.000 € / 10 pcs');
        self::assertSelectorTextContains('main', '2.200,00 €', '2.000 € in the MSCI World at 100 → 20 units × 110');
        self::assertSelectorTextContains('main', 'ahead by 2.300,00 €', '4.500 € − 2.200 €');
    }

    public function testPriceUpdateWithoutNetworkReportsTheFailure(): void
    {
        $depot = $this->depot();
        static::getContainer()->get(HoldingImporter::class)->import([TestData::holding('US5949181045', '870747', 'Microsoft', 9, 452.30, 245.00)], $depot);

        $this->client->request('POST', '/depot/prices', ['_token' => $this->csrfToken('depot-prices'), 'account' => $depot->getId()]);

        self::assertResponseRedirects('/depot/?account='.$depot->getId());
        $this->client->followRedirect();
        $this->assertFlash('the price service did not answer');
    }

    public function testANewPriceSymbolDropsTheOldPrices(): void
    {
        $depot = $this->depot();
        static::getContainer()->get(HoldingImporter::class)->import([TestData::holding('US02079K3059', 'A14Y6F', 'ALPHABET INC.CL.A DL-,001', 5, 160.00, 120.00)], $depot);
        $alphabet = $this->em->getRepository(Asset::class)->findOneBy(['isin' => 'US02079K3059'])->setTicker('WRONG.F')->setTickerCheckedAt(new \DateTimeImmutable());
        $this->em->flush();
        static::getContainer()->get(AssetPriceRepository::class)->store($alphabet, ['2026-01-02' => 140.0]);

        $crawler = $this->client->request('GET', '/depot/'.$depot->getId().'/position/US02079K3059/edit');
        $this->client->submit($crawler->selectButton('Save')->form(['asset[name]' => 'Alphabet A', 'asset[ticker]' => 'abea.de']));

        self::assertResponseRedirects('/depot/'.$depot->getId().'/position/US02079K3059');
        $alphabet = $this->reload($alphabet);
        self::assertSame('ABEA.DE', $alphabet->getTicker());
        self::assertSame('Alphabet A', $alphabet->getName());
        self::assertSame([], static::getContainer()->get(AssetPriceRepository::class)->getSeries($alphabet));
    }

    public function testAssetClassSetByHandSurvivesTheNextFetch(): void
    {
        $depot = $this->depot();
        $importer = static::getContainer()->get(HoldingImporter::class);
        $holding = TestData::holding('IE00B8GKDB10', 'A1T8FV', 'VA.FTSE A.W.H.D.Y.UETFDLD', 76, 81.64, 67.95);
        $importer->import([$holding], $depot);

        $crawler = $this->client->request('GET', '/depot/'.$depot->getId().'/position/IE00B8GKDB10/edit');
        $this->client->submit($crawler->selectButton('Save')->form(['asset[type]' => 'etf']));
        self::assertResponseRedirects('/depot/'.$depot->getId().'/position/IE00B8GKDB10');

        $importer->import([$holding], $this->reload($depot));
        self::assertSame(AssetType::ETF, $this->em->getRepository(Asset::class)->findOneBy(['isin' => 'IE00B8GKDB10'])->getType());
    }

    public function testCountryAndSectorAreEditable(): void
    {
        $depot = $this->depot();
        static::getContainer()->get(HoldingImporter::class)->import([TestData::holding('US5949181045', '870747', 'Microsoft', 9, 452.30, 245.00)], $depot);

        $crawler = $this->client->request('GET', '/depot/'.$depot->getId().'/position/US5949181045/edit');
        $this->client->submit($crawler->selectButton('Save')->form(['asset[country]' => 'US', 'asset[sector]' => 'Technology']));

        self::assertResponseRedirects();
        $crawler = $this->client->request('GET', '/depot/?account='.$depot->getId());
        self::assertStringContainsString('United States', $crawler->filter('[data-panel="country"] li')->text());
        self::assertStringContainsString('Technology', $crawler->filter('[data-panel="sector"] li')->text());
        self::assertStringContainsString('USD', $crawler->filter('[data-panel="currency"] li')->text());
        self::assertStringContainsString('100,0 %', $crawler->filter('[data-panel="currency"] li')->text());
    }

    public function testUnknownPositionIsNotFound(): void
    {
        $depot = $this->depot();

        $this->client->request('GET', '/depot/'.$depot->getId().'/position/US5949181045');

        self::assertResponseStatusCodeSame(404);
    }

    public function testFetchIsOnlyOfferedForDepots(): void
    {
        $checking = $this->data->subAccount($this->data->account());

        $this->client->request('GET', '/depot/'.$checking->getId().'/fetch');

        self::assertResponseStatusCodeSame(404);
    }

    private function depot()
    {
        return $this->data->subAccount($this->data->account(), 'DE11120300000000000001', SubAccountUsage::DEPOT);
    }
}
