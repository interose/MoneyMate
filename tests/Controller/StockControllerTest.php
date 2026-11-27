<?php

namespace App\Tests\Controller;

use App\Entity\StockChampion;
use App\Tests\Support\AppWebTestCase;

class StockControllerTest extends AppWebTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        foreach ([['Alpha AG', 'Kaufen', 'Kaufsignal', 10.0, 9.0], ['Beta SE', 'Nachkauf', 'Aufwärtstrend', 20.0, 25.0], ['Gamma Inc', 'Halten, ATH', 'Abwärtstrend', 1180.0, 1000.0]] as [$name, $comment, $trend, $price, $gd200]) {
            $this->em->persist((new StockChampion())->setName($name)->setWkn(substr(md5($name), 0, 6))->setIndustry('Test')
                ->setGeoPak10(10.0)->setProfitConsistency(90)->setLossRatio(2.0)->setDividendYield(1.0)
                ->setSharePrice($price)->setGd200($gd200)->setTrend($trend)->setComment($comment));
        }
        $this->em->flush();
    }

    public function testRecommendationFilterAndSearch(): void
    {
        $this->client->request('GET', '/stock/?comment=Kaufen');
        self::assertSelectorTextContains('#stock-list tbody', 'Alpha AG');
        self::assertSelectorTextNotContains('#stock-list tbody', 'Beta SE');

        $this->client->request('GET', '/stock/?query=Gamma');
        self::assertSelectorTextContains('#stock-list tbody', 'Gamma Inc');
        self::assertSelectorTextContains('#stock-list tbody', 'ATH');
        self::assertSelectorTextContains('#stock-list tbody', '1.180,00');
        self::assertSelectorTextContains('#stock-list tbody', '+18,0 %');
    }

    public function testOnlyKnownSortsAndFiltersAreUsed(): void
    {
        $this->client->request('GET', '/stock/?sort=name%20desc,%20s.id&dir=x&comment=Halten&trend=nope');

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('#stock-list tbody', 'Alpha AG');
        self::assertSelectorTextContains('#stock-list tbody', 'Gamma Inc');
    }

    public function testSortByDistanceToGd200(): void
    {
        $crawler = $this->client->request('GET', '/stock/?query=a&sort=vsGd200&dir=desc');

        $names = $crawler->filter('#stock-list tbody td:first-child .font-medium')->each(fn ($n) => $n->text());
        self::assertSame(['Gamma Inc', 'Alpha AG', 'Beta SE'], array_values(array_filter($names, fn ($n) => in_array($n, ['Alpha AG', 'Beta SE', 'Gamma Inc'], true))));
    }
}
