<?php

namespace App\Tests\Lib\Depot;

use App\Config\SecurityTransactionType;
use App\Config\SubAccountUsage;
use App\Entity\SecurityTransaction;
use App\Entity\SubAccount;
use App\Lib\Depot\BookingMatcher;
use App\Lib\Depot\HoldingImporter;
use App\Tests\Support\AppWebTestCase;
use App\Tests\Support\TestData;

class BookingMatcherTest extends AppWebTestCase
{
    public function testBuysSellsAndDividendsAreRecognizedByIsinOrWkn(): void
    {
        $depot = $this->depotHolding();
        $giro = $this->data->subAccount($this->data->account('Giro bank'));
        $this->data->setMain($giro);
        $this->data->transaction($giro, 'Wertpapierkauf', 220500, date: new \DateTime('2023-03-14'), description: 'MICROSOFT CORP. US5949181045 STK 9 Kurs 245,00');
        $this->data->transaction($giro, 'Ertragsgutschrift', 1540, date: new \DateTime('2026-05-08'), creditDebit: 'credit', description: 'ALLIANZ SE WKN 840400 Dividende');
        $this->data->transaction($giro, 'Wertpapierverkauf', 113075, date: new \DateTime('2026-06-01'), creditDebit: 'credit', description: 'US5949181045 Stück 2,5');
        $this->data->transaction($giro, 'Vorabpauschale', 312, description: 'Steuer US5949181045');
        $this->data->transaction($giro, 'Rechnung 18404001', 4999, description: 'Kundennr 1840400');

        $found = $this->matcher()->match($depot);

        self::assertSame(3, $found);
        $byType = [];
        foreach ($this->em->getRepository(SecurityTransaction::class)->findBy(['depot' => $depot]) as $st) {
            $byType[$st->getType()->value] = $st;
        }
        self::assertSame('9.000000', $byType['buy']->getQuantity());
        self::assertSame(220500, $byType['buy']->getAmount());
        self::assertSame('2023-03-14', $byType['buy']->getDate()->format('Y-m-d'));
        self::assertSame('Allianz', $byType['dividend']->getSecurity()->getName());
        self::assertNull($byType['dividend']->getQuantity());
        self::assertSame('2.500000', $byType['sell']->getQuantity());
        self::assertSame(SecurityTransactionType::SELL, $byType['sell']->getType());

        self::assertSame(0, $this->matcher()->match($depot), 'a booking is linked only once');
    }

    public function testClearingAccountReplacesTheMainAccount(): void
    {
        $depot = $this->depotHolding();
        $clearing = $this->data->subAccount($this->data->account('Clearing bank'), 'DE11120300000000000077');
        $other = $this->data->subAccount($this->data->account('Other bank'), 'DE11120300000000000088');
        $this->data->setMain($other);
        $depot->setClearingAccount($clearing);
        $this->em->flush();
        $this->data->transaction($clearing, 'Kauf', 50000, description: 'US5949181045');
        $this->data->transaction($other, 'Kauf', 70000, description: 'US5949181045');

        self::assertSame(1, $this->matcher()->match($depot), 'the main account is not searched any more');
        self::assertSame(50000, $this->em->getRepository(SecurityTransaction::class)->findOneBy(['depot' => $depot])->getAmount());
    }

    public function testWithoutClearingAccountOnlyTheMainAccountIsSearched(): void
    {
        $depot = $this->depotHolding();
        $main = $this->data->subAccount($this->data->account('Main bank'), 'DE11120300000000000077');
        $other = $this->data->subAccount($this->data->account('Other bank'), 'DE11120300000000000088');
        $this->data->setMain($main);
        $this->data->transaction($main, 'Kauf', 50000, description: 'US5949181045');
        $this->data->transaction($other, 'Kauf', 70000, description: 'US5949181045');

        self::assertSame(1, $this->matcher()->match($depot));
        self::assertSame(50000, $this->em->getRepository(SecurityTransaction::class)->findOneBy(['depot' => $depot])->getAmount());
    }

    /**
     * @dataProvider quantities
     */
    public function testQuantityFromBookingText(string $text, ?string $expected): void
    {
        self::assertSame($expected, BookingMatcher::quantity($text));
    }

    public static function quantities(): iterable
    {
        yield ['STK 9 KURS 245,00', '9.000000'];
        yield ['Stück 12,5', '12.500000'];
        yield ['STUECK 1.000', '1000.000000'];
        yield ['9 STK', '9.000000'];
        yield ['STK. 0.3456', '0.345600'];
        yield ['no quantity here', null];
    }

    private function depotHolding(): SubAccount
    {
        $depot = $this->data->subAccount($this->data->account(), 'DE11120300000000000001', SubAccountUsage::DEPOT);
        static::getContainer()->get(HoldingImporter::class)->import([
            TestData::holding('US5949181045', '870747', 'Microsoft', 9, 452.30, 245.00),
            TestData::holding('DE0008404005', '840400', 'Allianz', 12, 358.70, 198.50),
        ], $depot);

        return $depot;
    }

    private function matcher(): BookingMatcher
    {
        return static::getContainer()->get(BookingMatcher::class);
    }
}
