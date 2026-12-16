<?php

namespace App\Tests\Lib\Transaction;

use App\Entity\SubAccount;
use App\Lib\Transaction\StatementPeriod;
use App\Tests\Support\AppWebTestCase;

class StatementPeriodTest extends AppWebTestCase
{
    public function testAccountWithoutBookingsUsesTheDefault(): void
    {
        $sub = $this->data->subAccount($this->data->account());

        self::assertSame($this->day(90), $this->start($sub));
    }

    public function testRecentBookingKeepsTheDefault(): void
    {
        $sub = $this->data->subAccount($this->data->account());
        $this->data->transaction($sub, 'Recent', 100, date: new \DateTime('today -3 days'));

        self::assertSame($this->day(90), $this->start($sub));
    }

    public function testLongPauseStartsAWeekBeforeTheNewestBookingOfThisAccount(): void
    {
        $account = $this->data->account();
        $sub = $this->data->subAccount($account);
        $other = $this->data->subAccount($account, 'DE02120300000000202051');
        $this->data->transaction($sub, 'Older', 100, date: new \DateTime('today -200 days'));
        $this->data->transaction($sub, 'Newest', 100, date: new \DateTime('today -105 days'));
        $this->data->transaction($other, 'Other account', 100, date: new \DateTime('today -1 day'));

        self::assertSame($this->day(112), $this->start($sub));
    }

    private function start(SubAccount $subAccount): string
    {
        return static::getContainer()->get(StatementPeriod::class)->getStart($subAccount)->format('Y-m-d');
    }

    private function day(int $daysAgo): string
    {
        return (new \DateTimeImmutable(sprintf('today -%d days', $daysAgo)))->format('Y-m-d');
    }
}
