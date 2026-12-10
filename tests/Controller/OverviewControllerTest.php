<?php

namespace App\Tests\Controller;

use App\Tests\Support\AppWebTestCase;

class OverviewControllerTest extends AppWebTestCase
{
    public function testShowsTheMonthFiguresOfTheChosenMonth(): void
    {
        $sub = $this->data->subAccount($this->data->account());
        $this->data->setMain($sub);
        $group = $this->data->group('Overview housing', 10000);
        $category = $this->data->category('Overview rent', $group);
        $date = new \DateTime('2001-05-10');
        $this->data->transaction($sub, 'Landlord', 15000, $category, $date);
        $this->data->transaction($sub, 'Employer', 300000, null, $date, 'credit');
        $this->data->transaction($sub, 'Unknown shop', 2500, null, $date);
        // bookings of a depot's clearing account stay out of the Overview
        $clearing = $this->data->subAccount($this->data->account('Depot bank'), 'DE11120300000000000077');
        $this->data->transaction($clearing, 'Wertpapierkauf', 220500, $category, $date);

        $crawler = $this->client->request('GET', '/?month=2001-05');

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('main header', 'May 2001');
        self::assertSelectorTextContains('main', '+3.000,00 €');
        self::assertSelectorTextContains('main', '−175,00 €');
        self::assertSelectorTextContains('#cat-h + a, section[aria-labelledby="cat-h"]', 'Overview housing');
        self::assertSelectorTextContains('section[aria-labelledby="cat-h"]', 'Uncategorized');
        self::assertSelectorTextContains('section[aria-labelledby="big-h"]', 'Landlord');
        self::assertSame('2', trim($crawler->filter('main header a .font-num')->text()), 'uncategorized badge counts income too');

        $months = json_decode($crawler->filter('[data-controller="dashboard-chart"]')->attr('data-dashboard-chart-months-value'), true);
        self::assertCount(12, $months);
        self::assertEquals(['label' => 'May', 'title' => 'May 2001', 'income' => 3000, 'spending' => 175], end($months));
    }

    public function testInvalidMonthFallsBackToTheCurrentMonth(): void
    {
        $this->client->request('GET', '/?month=nonsense');

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('main header', (new \DateTime())->format('F Y'));
    }
}
