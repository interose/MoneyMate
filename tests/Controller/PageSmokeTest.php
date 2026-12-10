<?php

namespace App\Tests\Controller;

use App\Tests\Support\AppWebTestCase;

/**
 * Every page renders in the Graphite frame without errors.
 */
class PageSmokeTest extends AppWebTestCase
{
    /**
     * @dataProvider pageProvider
     */
    public function testPageRenders(string $url, string $heading, bool $inNavigation = true): void
    {
        $this->client->request('GET', $url);

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('main h1', $heading);
        if ($inNavigation) {
            self::assertSelectorTextContains('nav[aria-label="Main"] a[aria-current="page"]', $heading);
        }
    }

    public static function pageProvider(): iterable
    {
        yield 'overview' => ['/', 'Overview'];
        yield 'transactions' => ['/transaction', 'Transactions'];
        yield 'depot' => ['/depot/', 'Depot'];
        // the menu entry only shows while Stock Champions is enabled in the settings
        yield 'stock champions' => ['/stock/', 'Stock Champions', false];
        yield 'categories' => ['/settings/categories/', 'Categories'];
        yield 'rules' => ['/settings/rules/', 'Rules'];
        yield 'accounts' => ['/settings/account/', 'Accounts'];
        yield 'settings' => ['/settings/', 'Settings'];
    }

    public function testWizardStartRendersWithoutNavigationHighlightOfAnotherPage(): void
    {
        $this->client->request('GET', '/settings/account/step1');

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('main h1', 'Add bank connection');
        self::assertSelectorTextContains('nav[aria-label="Main"] a[aria-current="page"]', 'Accounts');
    }

    public function testThemeCookieIsApplied(): void
    {
        $this->client->getCookieJar()->set(new \Symfony\Component\BrowserKit\Cookie('mm_theme', 'light'));
        $this->client->request('GET', '/settings/');

        self::assertSelectorExists('html[data-theme="light"][data-theme-pref="light"]');
    }
}
