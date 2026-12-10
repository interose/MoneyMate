<?php

namespace App\Tests\Controller;

use App\Config\SubAccountUsage;
use App\Entity\HoldingSnapshot;
use App\Entity\SecurityTransaction;
use App\Entity\StockChampion;
use App\Lib\Depot\BookingMatcher;
use App\Lib\Depot\HoldingImporter;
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
        self::assertSelectorExists('[data-controller="depot-chart"]');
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
        self::assertSelectorTextContains('main', 'Net invested');
        self::assertSelectorTextContains('main', '2.205,00 €');
        self::assertSelectorTextContains('#bookings-h + span', 'the main account');
        $bookings = $crawler->filter('section[aria-labelledby="bookings-h"]')->text();
        self::assertStringContainsString('+6,41 €', $bookings);
        self::assertStringContainsString('−2.205,00 €', $bookings);
        self::assertStringContainsString('9 pcs', $bookings);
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
        $bookings = $this->em->getRepository(SecurityTransaction::class)->findBy(['depot' => $depot]);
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
