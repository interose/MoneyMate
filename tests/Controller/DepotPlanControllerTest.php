<?php

namespace App\Tests\Controller;

use App\Config\AssetTransactionType;
use App\Config\AssetType;
use App\Config\SubAccountUsage;
use App\Entity\Asset;
use App\Entity\AssetTransaction;
use App\Entity\SubAccount;
use App\Lib\Depot\HoldingImporter;
use App\Tests\Support\AppWebTestCase;
use App\Tests\Support\TestData;

class DepotPlanControllerTest extends AppWebTestCase
{
    public function testAssumptionsAreSavedAndFeedTheGoal(): void
    {
        $depot = $this->depot();
        $url = '/depot/plan?account='.$depot->getId();

        $crawler = $this->client->request('GET', $url);
        self::assertResponseIsSuccessful();
        self::assertStringContainsString('enter a monthly gap', $crawler->filter('main')->text());
        self::assertStringContainsString('buys − sells): 100 €', $crawler->filter('form[name="plan"]')->text(), '1.200 € bought in 12 months');

        $year = (int) date('Y') + 10;
        $this->client->submit($crawler->selectButton('Save and calculate')->form([
            'plan[gap]' => '800', 'plan[withdrawalRate]' => '4', 'plan[savings]' => '500', 'plan[targetYear]' => $year,
        ]));
        self::assertResponseRedirects($url);

        $crawler = $this->client->followRedirect();
        $text = $crawler->filter('main')->text();
        self::assertStringContainsString('240.000 €', $text);
        self::assertStringContainsString('800 € a month at 4,0 %', $text);
        self::assertStringContainsString('In '.$year.' at 5 %', $text);
        self::assertCount(3, $crawler->filter('section[aria-labelledby="sc-h"] tbody tr'));
        self::assertSame('800.00', $crawler->filter('#plan_gap')->attr('value'));

        $tile = $this->client->request('GET', '/depot/?account='.$depot->getId())->filter('a[href="'.$url.'"]');
        self::assertCount(2, $tile, 'button in the header and link in the tile');
        self::assertSelectorTextContains('main', 'of 240.000 €');
    }

    public function testInvalidAssumptionsAreRejected(): void
    {
        $url = '/depot/plan?account='.$this->depot()->getId();
        $crawler = $this->client->request('GET', $url);
        $this->client->submit($crawler->selectButton('Save and calculate')->form([
            'plan[gap]' => '-1', 'plan[withdrawalRate]' => '0', 'plan[targetYear]' => '1999',
        ]));

        self::assertResponseStatusCodeSame(422);
        self::assertSelectorCount(3, '.mm-error');
    }

    public function testWhereYouStandShowsTheTer(): void
    {
        $depot = $this->depot();
        $etf = $this->em->getRepository(Asset::class)->findOneBy(['isin' => 'IE00B8GKDB10']);
        self::assertSame(AssetType::ETF, $etf->getType());
        $stand = fn (): string => $this->client->request('GET', '/depot/plan?account='.$depot->getId())->filter('section[aria-labelledby="st-h"]')->text();
        self::assertStringContainsString('1 without TER', $stand());

        $crawler = $this->client->request('GET', '/depot/'.$depot->getId().'/position/IE00B8GKDB10/edit');
        $this->client->submit($crawler->selectButton('Save')->form(['asset[ter]' => '0.29']));
        self::assertResponseRedirects();

        self::assertStringContainsString('0,29 % · ≈ 3 €/yr', $stand(), '0,29 % of 1.000 €');
    }

    public function testWithoutHoldingsItLeadsToTheDepot(): void
    {
        $depot = $this->data->subAccount($this->data->account(), 'DE11120300000000000002', SubAccountUsage::DEPOT);
        $this->client->request('GET', '/depot/plan?account='.$depot->getId());

        self::assertResponseRedirects('/depot/?account='.$depot->getId());
    }

    /** 10 × 100 € in an ETF, bought for 1.200 € last month */
    private function depot(): SubAccount
    {
        $depot = $this->data->subAccount($this->data->account(), 'DE11120300000000000001', SubAccountUsage::DEPOT);
        static::getContainer()->get(HoldingImporter::class)->import([TestData::holding('IE00B8GKDB10', 'A1T8FV', 'VANGUARD FTSE UCITS ETF', 10, 100, 120)], $depot);
        $this->em->persist((new AssetTransaction())->setDepot($depot)->setType(AssetTransactionType::BUY)
            ->setAsset($this->em->getRepository(Asset::class)->findOneBy(['isin' => 'IE00B8GKDB10']))
            ->setDate(new \DateTimeImmutable('-1 month'))->setAmount(120000));
        $this->em->flush();

        return $depot;
    }
}
