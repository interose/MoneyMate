<?php

namespace App\Tests\Controller;

use App\Config\SecurityTransactionType;
use App\Config\SubAccountUsage;
use App\Entity\Security;
use App\Entity\SecurityTransaction;
use App\Entity\SubAccount;
use App\Lib\Depot\BookingMatcher;
use App\Lib\Depot\HoldingImporter;
use App\Tests\Support\AppWebTestCase;
use App\Tests\Support\TestData;

class DepotBookingControllerTest extends AppWebTestCase
{
    public function testAddBookingByHandCreatesTheSecurity(): void
    {
        $depot = $this->depot();

        $crawler = $this->client->request('GET', '/depot/'.$depot->getId().'/bookings/new');
        $form = $crawler->selectButton('Save')->form([
            'security_transaction[isin]' => 'us5949181045',
            'security_transaction[securityName]' => 'Microsoft',
            'security_transaction[type]' => 'buy',
            'security_transaction[date]' => '2021-04-12',
            'security_transaction[quantity]' => '2.5',
            'security_transaction[amount]' => '612.40',
        ]);
        $this->client->submit($form);

        self::assertResponseRedirects('/depot/'.$depot->getId().'/bookings');
        $booking = $this->em->getRepository(SecurityTransaction::class)->findOneBy(['depot' => $depot]);
        self::assertSame(SecurityTransactionType::BUY, $booking->getType());
        self::assertSame(61240, $booking->getAmount());
        self::assertSame('2.500000', $booking->getQuantity());
        self::assertSame('2021-04-12', $booking->getDate()->format('Y-m-d'));
        self::assertTrue($booking->isManual());
        self::assertSame('Microsoft', $this->em->getRepository(Security::class)->findOneBy(['isin' => 'US5949181045'])->getName());

        $this->client->request('GET', '/depot/'.$depot->getId().'/bookings');
        self::assertSelectorTextContains('table.mm-table', 'entered by hand');
        self::assertSelectorTextContains('table.mm-table', '−612,40 €');
    }

    public function testAddFromThePositionPagePrefillsTheIsinAndReturnsThere(): void
    {
        $depot = $this->depot();
        $back = '/depot/'.$depot->getId().'/position/US5949181045';

        $crawler = $this->client->request('GET', '/depot/'.$depot->getId().'/bookings/new?isin=US5949181045&back='.urlencode($back));
        $form = $crawler->selectButton('Save')->form();
        self::assertSame('US5949181045', $form['security_transaction[isin]']->getValue());

        $form->setValues(['security_transaction[type]' => 'dividend', 'security_transaction[amount]' => '6.41']);
        $this->client->submit($form);

        self::assertResponseRedirects($back);
    }

    public function testInvalidIsinIsRejected(): void
    {
        $depot = $this->depot();

        $crawler = $this->client->request('GET', '/depot/'.$depot->getId().'/bookings/new');
        $this->client->submit($crawler->selectButton('Save')->form([
            'security_transaction[isin]' => 'US5949181046',
            'security_transaction[type]' => 'dividend',
            'security_transaction[date]' => '2021-04-12',
            'security_transaction[amount]' => '6.41',
        ]));

        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('.mm-error', 'not a valid ISIN');
    }

    public function testRecognizedBookingIsIgnoredAndRestoredManualOneDeleted(): void
    {
        $depot = $this->depot();
        $giro = $this->data->subAccount($this->data->account('Giro bank'), 'DE11120300000000000077');
        $this->data->setMain($giro);
        static::getContainer()->get(HoldingImporter::class)->import([TestData::holding('US5949181045', '870747', 'Microsoft', 2, 452.30, 250.00)], $depot);
        $this->data->transaction($giro, 'Wertpapierkauf', 50000, description: 'MICROSOFT US5949181045 STK 2');
        static::getContainer()->get(BookingMatcher::class)->match($depot);
        $recognized = $this->em->getRepository(SecurityTransaction::class)->findOneBy(['depot' => $depot]);
        $manual = (new SecurityTransaction())->setDepot($depot)->setSecurity($recognized->getSecurity())
            ->setType(SecurityTransactionType::DIVIDEND)->setDate(new \DateTimeImmutable('2022-05-01'))->setAmount(641);
        $this->em->persist($manual);
        $this->em->flush();
        $recognizedId = $recognized->getId();
        $manualId = $manual->getId();

        $this->client->request('POST', '/depot/booking/'.$recognizedId.'/delete', ['_token' => $this->csrfToken('booking-'.$recognizedId)]);
        self::assertResponseRedirects('/depot/'.$depot->getId().'/bookings');
        $this->client->request('POST', '/depot/booking/'.$manualId.'/delete', ['_token' => $this->csrfToken('booking-'.$manualId)]);

        $this->em->clear();
        self::assertTrue($this->em->find(SecurityTransaction::class, $recognizedId)->isIgnored());
        self::assertNull($this->em->find(SecurityTransaction::class, $manualId));

        $crawler = $this->client->request('GET', '/depot/?account='.$depot->getId());
        self::assertStringContainsString('No bookings recognized yet', $crawler->filter('section[aria-labelledby="bookings-h"]')->text(), 'ignored ones are left out');

        $this->client->request('POST', '/depot/booking/'.$recognizedId.'/restore', ['_token' => $this->csrfToken('booking-'.$recognizedId)]);
        $this->em->clear();
        self::assertFalse($this->em->find(SecurityTransaction::class, $recognizedId)->isIgnored());
    }

    public function testBookingsPageOnlyForDepots(): void
    {
        $checking = $this->data->subAccount($this->data->account());

        $this->client->request('GET', '/depot/'.$checking->getId().'/bookings');

        self::assertResponseStatusCodeSame(404);
    }

    private function depot(): SubAccount
    {
        return $this->data->subAccount($this->data->account(), 'DE11120300000000000001', SubAccountUsage::DEPOT);
    }
}
