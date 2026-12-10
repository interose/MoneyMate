<?php

namespace App\Tests\Lib\Depot;

use App\Config\SecurityType;
use App\Config\SubAccountUsage;
use App\Entity\HoldingSnapshot;
use App\Entity\Security;
use App\Lib\Depot\HoldingImporter;
use App\Tests\Support\AppWebTestCase;
use App\Tests\Support\TestData;

class HoldingImporterTest extends AppWebTestCase
{
    public function testFirstImportCreatesSecuritiesAndTheDaySnapshot(): void
    {
        $depot = $this->depot();

        $stats = $this->importer()->import([
            TestData::holding('US5949181045', '870747', 'MICROSOFT CORP. DL-,00000625', 9, 452.30, 245.00),
            TestData::holding('IE00BK5BQT80', 'A2PKXG', 'VANGUARD FTSE ALL-WORLD U.ETF', 162.5, 132.86, 98.40, value: 21589.75),
            TestData::holding(null, null, 'Without ISIN', 1, 10.0, null),
        ], $depot, new \DateTimeImmutable('2026-12-01'));

        self::assertSame(2, $stats->positions);
        self::assertSame(2, $stats->newSecurities);
        self::assertSame(1, $stats->skipped);
        self::assertSame(407070 + 2158975, $stats->value, 'bank value wins, quantity × price otherwise');

        $msft = $this->em->getRepository(Security::class)->findOneBy(['isin' => 'US5949181045']);
        self::assertSame('870747', $msft->getWkn());
        self::assertSame(SecurityType::STOCK, $msft->getType());
        $etf = $this->em->getRepository(Security::class)->findOneBy(['isin' => 'IE00BK5BQT80']);
        self::assertSame(SecurityType::ETF, $etf->getType());

        $snapshot = $this->em->getRepository(HoldingSnapshot::class)->findOneBy(['security' => $etf]);
        self::assertSame('162.500000', $snapshot->getQuantity());
        self::assertSame('132.8600', $snapshot->getPrice());
        self::assertSame('98.4000', $snapshot->getAcquisitionPrice());
        self::assertSame('2026-12-01', $snapshot->getDate()->format('Y-m-d'));
    }

    public function testFetchingAgainOnTheSameDayReplacesThatDayButKeepsEarlierDays(): void
    {
        $depot = $this->depot();
        $importer = $this->importer();
        $msft = fn (float $price) => TestData::holding('US5949181045', '870747', 'Microsoft', 9, $price, 245.00);
        $siemens = TestData::holding('DE0007236101', '723610', 'Siemens', 14, 214.65, 158.20);

        $importer->import([$msft(440.00), $siemens], $depot, new \DateTimeImmutable('2026-12-01'));
        $importer->import([$msft(450.00), $siemens], $depot, new \DateTimeImmutable('2026-12-02 08:00'));
        $stats = $importer->import([$msft(452.30)], $depot, new \DateTimeImmutable('2026-12-02 17:30'));

        self::assertSame(0, $stats->newSecurities);
        $repository = $this->em->getRepository(HoldingSnapshot::class);
        $today = $repository->findBy(['subAccount' => $depot, 'date' => new \DateTimeImmutable('2026-12-02')]);
        self::assertCount(1, $today, 'Siemens was sold during the day');
        self::assertSame('452.3000', $today[0]->getPrice());
        self::assertCount(2, $repository->findBy(['subAccount' => $depot, 'date' => new \DateTimeImmutable('2026-12-01')]));
        self::assertSame(['2026-12-01' => 396000 + 300510, '2026-12-02' => 407070], $repository->getValueByDay($depot));
    }

    public function testDepotListingNamesASecurityCreatedFromABooking(): void
    {
        $depot = $this->depot();
        static::getContainer()->get(\App\Lib\Depot\SecurityResolver::class)->resolve('IE00BK5BQT80');
        $this->em->flush();

        $this->importer()->import([TestData::holding('IE00BK5BQT80', 'A2PKXG', 'VANGUARD FTSE ALL-WORLD U.ETF', 1, 100.0, null)], $depot);

        $security = $this->em->getRepository(Security::class)->findOneBy(['isin' => 'IE00BK5BQT80']);
        self::assertSame('VANGUARD FTSE ALL-WORLD U.ETF', $security->getName());
        self::assertSame(SecurityType::ETF, $security->getType());
        self::assertSame('A2PKXG', $security->getWkn());
    }

    private function depot()
    {
        return $this->data->subAccount($this->data->account(), 'DE11120300000000000001', SubAccountUsage::DEPOT);
    }

    private function importer(): HoldingImporter
    {
        return static::getContainer()->get(HoldingImporter::class);
    }
}
