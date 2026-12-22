<?php

namespace App\Tests\Controller;

use App\Entity\Transaction;
use App\Repository\TransactionRepository;
use App\Tests\Support\AppWebTestCase;

class TransactionControllerTest extends AppWebTestCase
{
    public function testMonthListAndSearch(): void
    {
        $sub = $this->data->subAccount($this->data->account());
        $this->data->setMain($sub);
        $this->data->transaction($sub, 'Listed payee', 4321, null, new \DateTime('2001-03-05'), description: 'Rent March');

        $this->client->request('GET', '/transaction?month=3&year=2001');
        self::assertSelectorTextContains('table.mm-grid', 'Listed payee');
        self::assertSelectorTextContains('table.mm-grid', '−43,21 €');

        $this->client->request('GET', '/transaction?month=4&year=2001');
        self::assertSelectorTextNotContains('table.mm-grid', 'Listed payee');

        $this->client->request('GET', '/transaction?query=Rent%20March');
        self::assertSelectorTextContains('table.mm-grid', 'Listed payee');
    }

    public function testShortSearchTermsShowTheMonth(): void
    {
        $main = $this->data->subAccount($this->data->account());
        $this->data->setMain($main);
        $this->data->transaction($main, 'March payee', 1000, null, new \DateTime('2001-03-05'));
        $this->data->transaction($main, 'April payee', 1000, null, new \DateTime('2001-04-05'));

        $this->client->request('GET', '/transaction?month=3&year=2001&query=pa');
        self::assertSelectorTextContains('table.mm-grid', 'March payee');
        self::assertSelectorTextNotContains('table.mm-grid', 'April payee');

        $this->client->request('GET', '/transaction?month=3&year=2001&query=pay');
        self::assertSelectorTextContains('table.mm-grid', 'April payee');
    }

    public function testSearchListsTheNewestMatchesUpToTheLimit(): void
    {
        $main = $this->data->subAccount($this->data->account());
        $this->data->setMain($main);
        $day = new \DateTimeImmutable('2001-01-01');
        for ($i = 0; $i <= TransactionRepository::SEARCH_LIMIT; ++$i) {
            $this->data->transaction($main, 'Bakery '.($i + 1), 100, null, \DateTime::createFromImmutable($day->modify("+$i days")));
        }
        $this->data->transaction($main, 'Rabatt 5% heute', 100, null, new \DateTime('2001-01-01'));
        $this->data->transaction($main, 'Rabatt 50 heute', 100, null, new \DateTime('2001-01-01'));

        $crawler = $this->client->request('GET', '/transaction?query=bakery');
        self::assertCount(TransactionRepository::SEARCH_LIMIT, $crawler->filter('tr[id^="transaction-list-item-"]'));
        self::assertSelectorTextContains('table.mm-grid', 'Showing the newest 500 of 501 matches');
        self::assertSelectorTextContains('table.mm-grid', 'Bakery 501');
        self::assertSelectorTextNotContains('table.mm-grid', 'Bakery 1 ');

        $crawler = $this->client->request('GET', '/transaction?query=5%25%20h');
        self::assertCount(1, $crawler->filter('tr[id^="transaction-list-item-"]'));
        self::assertSelectorTextNotContains('table.mm-grid', 'Showing the newest');
    }

    public function testOnlyTheMainAccountIsListed(): void
    {
        $main = $this->data->subAccount($this->data->account());
        $clearing = $this->data->subAccount($this->data->account('Depot bank'), 'DE11120300000000000077');
        $this->data->setMain($main);
        $this->data->transaction($main, 'Main payee', 1000, null, new \DateTime('2001-03-05'));
        $this->data->transaction($clearing, 'Wertpapierkauf', 220500, null, new \DateTime('2001-03-06'));

        $this->client->request('GET', '/transaction?month=3&year=2001');
        self::assertSelectorTextContains('table.mm-grid', 'Main payee');
        self::assertSelectorTextNotContains('table.mm-grid', 'Wertpapierkauf');

        $this->client->request('GET', '/transaction?query=Wertpapierkauf');
        self::assertSelectorTextContains('table.mm-grid', 'No transactions match');
    }

    public function testFetchButtonShowsTheProgressBox(): void
    {
        $this->data->setMain($this->data->subAccount($this->data->account('Giro bank')));

        $crawler = $this->client->request('GET', '/transaction');

        self::assertSelectorExists('[data-controller="fetch-progress"][data-fetch-progress-frame-value="transaction-list"] a[data-action="fetch-progress#start"]');
        $box = $crawler->filter('template[data-fetch-progress-target="card"]')->html();
        self::assertStringContainsString('Talking to the bank', $box);
        self::assertStringContainsString('Giro bank', $box);
    }

    public function testUnknownSortDirectionIsIgnored(): void
    {
        $this->data->setMain($this->data->subAccount($this->data->account()));

        $this->client->request('GET', '/transaction?sort=valutaDate&sortDirection=asc,%20t.id');

        self::assertResponseIsSuccessful();
    }

    public function testSetCategoryFromTheGrid(): void
    {
        $sub = $this->data->subAccount($this->data->account());
        $category = $this->data->category('Grid category');
        $transaction = $this->data->transaction($sub, 'Grid payee', 100);

        $this->client->request('POST', '/transaction/set-category', ['transactionId' => $transaction->getId(), 'categoryId' => $category->getId(), '_token' => $this->csrfToken('transaction-category')], [], ['HTTP_ACCEPT' => 'text/vnd.turbo-stream.html']);

        self::assertResponseIsSuccessful();
        self::assertStringContainsString('Grid category', $this->client->getResponse()->getContent());
        $transaction = $this->reload($transaction);
        self::assertSame($category->getId(), $transaction->getCategory()->getId());
    }

    public function testSetCategoryOfUnknownTransactionIsNotFound(): void
    {
        $this->client->request('POST', '/transaction/set-category', ['transactionId' => 0, 'categoryId' => 0, '_token' => $this->csrfToken('transaction-category')]);

        self::assertResponseStatusCodeSame(404);
    }

    public function testSetCategoryWithoutTokenIsRefused(): void
    {
        $sub = $this->data->subAccount($this->data->account());
        $category = $this->data->category('Forged category');
        $transaction = $this->data->transaction($sub, 'Forged payee', 100);

        $this->client->request('POST', '/transaction/set-category', ['transactionId' => $transaction->getId(), 'categoryId' => $category->getId()]);

        // access denied without a login: the firewall answers 401
        self::assertResponseStatusCodeSame(401);
        self::assertNull($this->reload($transaction)->getCategory());
    }

    public function testEditModalShowsTheTransaction(): void
    {
        $sub = $this->data->subAccount($this->data->account());
        $transaction = $this->data->transaction($sub, 'Modal payee', 2500, description: 'Modal purpose');

        $this->client->request('GET', '/transaction/'.$transaction->getId().'/update');

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('turbo-frame#mdl', 'Modal payee');
        self::assertSelectorTextContains('turbo-frame#mdl', 'Modal purpose');
        self::assertNotNull($this->em->find(Transaction::class, $transaction->getId()));
    }
}
