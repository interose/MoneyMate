<?php

namespace App\Tests\Controller;

use App\Config\SubAccountUsage;
use App\Entity\HoldingSnapshot;
use App\Entity\StockChampion;
use App\Lib\Depot\HoldingImporter;
use App\Tests\Support\AppWebTestCase;
use App\Tests\Support\TestData;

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
