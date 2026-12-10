<?php

namespace App\Tests\Lib\Depot;

use App\Config\SecurityTransactionType;
use App\Config\SubAccountUsage;
use App\Entity\Security;
use App\Entity\SecurityTransaction;
use App\Entity\SubAccount;
use App\Lib\Depot\BookingMatcher;
use App\Lib\Depot\HoldingImporter;
use App\Lib\Manager\DepotBookingManager;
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

    public function testUnknownIsinInASecuritiesBookingCreatesTheSecurity(): void
    {
        $depot = $this->depotHolding();
        $giro = $this->data->subAccount($this->data->account('Giro bank'), 'DE11120300000000000077');
        $this->data->setMain($giro);
        $this->data->transaction($giro, 'comdirect', 151000, date: new \DateTime('2024-02-01'), creditDebit: 'credit', description: 'WERTPAPIERVERKAUF PROCTER GAMBLE US7427181091 STK 10');
        $this->data->transaction($giro, 'Miete', 90000, description: 'IBAN DE02120300000000202051 Kauf');
        $this->data->transaction($giro, 'Vorabpauschale', 312, description: 'Steuer Wertpapier IE00B4L5Y983');

        self::assertSame(1, $this->matcher()->match($depot));

        $sell = $this->em->getRepository(SecurityTransaction::class)->findOneBy(['depot' => $depot]);
        self::assertSame(SecurityTransactionType::SELL, $sell->getType());
        self::assertSame('US7427181091', $sell->getSecurity()->getIsin());
        self::assertSame('PROCTER GAMBLE', $sell->getSecurity()->getName());
        self::assertSame('10.000000', $sell->getQuantity());
        self::assertNull($this->em->getRepository(Security::class)->findOneBy(['isin' => 'IE00B4L5Y983']), 'tax bookings create nothing');
    }

    /**
     * Real comdirect clearing-account texts: the ISIN glued to the words around it.
     */
    public function testComdirectBookingTexts(): void
    {
        $depot = $this->depotHolding();
        $giro = $this->data->subAccount($this->data->account('Giro bank'), 'DE11120300000000000077');
        $this->data->setMain($giro);
        $this->data->transaction($giro, '', 2500, description: 'SVWZ+WP.ABRECHNUNG 0430698640001Kauf ISINIE00BYZK4552ISHS IV.AUTO.+ROBOTIC.ETF');
        $this->data->transaction($giro, '', 41230, creditDebit: 'credit', description: 'SVWZ+WP.ABRECHNUNG 0430559107001Verkauf ISINUS26740W1099D.WAVE QUANTUM DL.,0001');
        $this->data->transaction($giro, '', 380, creditDebit: 'credit', description: 'SVWZ+Zins/DividendeISIN US0378331005 APPLE INC');
        $this->data->transaction($giro, 'Marcus', 2500, creditDebit: 'credit', description: 'MREF+8018660390.KGSSPLSP.01CRED+DE65ING00000011894SVWZ+Sparplan ISIN IE00BYZK4552ISHS IV.AUTO');

        self::assertSame(3, $this->matcher()->match($depot), 'the direct debit for the savings plan is not a security booking');

        $byIsin = [];
        foreach ($this->em->getRepository(SecurityTransaction::class)->findBy(['depot' => $depot]) as $st) {
            $byIsin[$st->getSecurity()->getIsin()] = $st;
        }
        self::assertSame(SecurityTransactionType::BUY, $byIsin['IE00BYZK4552']->getType());
        self::assertSame('ISHS IV.AUTO.+ROBOTIC.ETF', $byIsin['IE00BYZK4552']->getSecurity()->getName());
        self::assertSame(SecurityTransactionType::SELL, $byIsin['US26740W1099']->getType());
        self::assertSame('D.WAVE QUANTUM', $byIsin['US26740W1099']->getSecurity()->getName());
        self::assertSame(SecurityTransactionType::DIVIDEND, $byIsin['US0378331005']->getType());
        self::assertSame('APPLE INC', $byIsin['US0378331005']->getSecurity()->getName());
    }

    public function testBookingTextNamesAreRepaired(): void
    {
        $depot = $this->depotHolding();
        $giro = $this->data->subAccount($this->data->account('Giro bank'), 'DE11120300000000000077');
        $this->data->setMain($giro);
        $booking = $this->data->transaction($giro, '', 380, creditDebit: 'credit', description: 'SVWZ+Zins/DividendeISIN US0378331005 APPLE INC');
        $apple = (new Security())->setIsin('US0378331005')->setName('SVWZ+Zins');
        $this->em->persist($apple);
        $this->em->persist((new SecurityTransaction())->setDepot($depot)->setSecurity($apple)->setTransaction($booking)
            ->setType(SecurityTransactionType::DIVIDEND)->setDate(new \DateTimeImmutable())->setAmount(380));
        $this->em->flush();

        $this->matcher()->match($depot);

        self::assertSame('APPLE INC', $this->em->getRepository(Security::class)->findOneBy(['isin' => 'US0378331005'])->getName());
    }

    public function testIgnoredBookingIsNotRecognizedAgain(): void
    {
        $depot = $this->depotHolding();
        $giro = $this->data->subAccount($this->data->account('Giro bank'), 'DE11120300000000000077');
        $this->data->setMain($giro);
        $this->data->transaction($giro, 'Kauf', 50000, description: 'US5949181045');
        $this->matcher()->match($depot);
        $booking = $this->em->getRepository(SecurityTransaction::class)->findOneBy(['depot' => $depot]);
        static::getContainer()->get(DepotBookingManager::class)->remove($booking);

        self::assertSame(0, $this->matcher()->match($depot));
        self::assertTrue($this->em->getRepository(SecurityTransaction::class)->findOneBy(['depot' => $depot])->isIgnored());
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
