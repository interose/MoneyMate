<?php

namespace App\Tests\Controller;

use App\Entity\Transaction;
use App\Tests\Support\AppWebTestCase;
use Fhp\Model\StatementOfAccount\Transaction as FhpTransaction;

/**
 * The statement fetch after a confirmed TAN: the bank result is already in the
 * session (as the TAN poll leaves it), so no bank is contacted.
 */
class FetchStatementsTest extends AppWebTestCase
{
    public function testStoredResultIsImportedAndCategorizedByRules(): void
    {
        $account = $this->data->account();
        $sub = $this->data->subAccount($account);
        $category = $this->data->category('Groceries test');
        $this->data->rule('Rewe', 'rewe', $category);

        $this->withSession(['fints_result_statementsofaccount_'.$account->getId() => [
            $this->bankTransaction('REWE Markt', 19.99),
            $this->bankTransaction('Unknown', 5.0),
            $this->bankTransaction('Pending', 1.0, booked: false),
        ]]);

        $this->client->request('GET', '/account/'.$sub->getId().'/update-statements', [], [], ['HTTP_TURBO_FRAME' => 'transaction-list']);

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('turbo-frame#transaction-list', '2 new transactions imported');
        self::assertSelectorTextContains('turbo-frame#transaction-list', '1 categorized by rules');

        $rewe = $this->em->getRepository(Transaction::class)->findOneBy(['name' => 'REWE Markt', 'subAccount' => $sub]);
        self::assertSame(1999, $rewe->getAmount(), 'cents are rounded, not truncated');
        self::assertSame($category->getId(), $rewe->getCategory()->getId());
        $account = $this->reload($account);
        self::assertNotNull($account->getLastFetchedAt());
    }

    public function testTanPollWithoutPendingConfirmationLetsTheCallerContinue(): void
    {
        $account = $this->data->account();

        $this->client->request('POST', '/account/tan-poll/'.$account->getId());

        self::assertResponseStatusCodeSame(200);
    }

    private function bankTransaction(string $name, float $amount, bool $booked = true): FhpTransaction
    {
        $transaction = new FhpTransaction();
        $transaction->setName($name);
        $transaction->setAmount($amount);
        $transaction->setCreditDebit(FhpTransaction::CD_DEBIT);
        $transaction->setBooked($booked);
        $transaction->setBookingDate(new \DateTime());
        $transaction->setValutaDate(new \DateTime());
        $transaction->setBookingText('Kartenzahlung');
        $transaction->setDescription1('Einkauf');
        $transaction->setDescription2('');
        $transaction->setBankCode('12030000');
        $transaction->setAccountNumber('DE02120300000000202051');
        $transaction->setStructuredDescription([]);

        return $transaction;
    }
}
