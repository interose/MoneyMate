<?php

namespace App\Tests\EventSubscriber;

use App\Tests\Support\AppWebTestCase;

class CrossSiteRequestSubscriberTest extends AppWebTestCase
{
    private const CROSS_SITE_IMAGE = ['HTTP_SEC_FETCH_SITE' => 'cross-site', 'HTTP_SEC_FETCH_MODE' => 'no-cors', 'HTTP_SEC_FETCH_DEST' => 'image'];
    private const CROSS_SITE_LINK = ['HTTP_SEC_FETCH_SITE' => 'cross-site', 'HTTP_SEC_FETCH_MODE' => 'navigate', 'HTTP_SEC_FETCH_DEST' => 'document'];
    private const CROSS_SITE_FORM = ['HTTP_SEC_FETCH_SITE' => 'cross-site', 'HTTP_SEC_FETCH_MODE' => 'navigate', 'HTTP_SEC_FETCH_DEST' => 'document', 'HTTP_ORIGIN' => 'https://evil.example'];

    public function testOtherHostNamesAreRefused(): void
    {
        $this->client->request('GET', '/', [], [], ['HTTP_HOST' => 'rebind.evil.example']);

        self::assertResponseStatusCodeSame(400);
    }

    public function testLocalHostNamesWork(): void
    {
        foreach (['localhost', '127.0.0.1:8000', '[::1]:8000'] as $host) {
            $this->client->request('GET', '/', [], [], ['HTTP_HOST' => $host]);
            self::assertResponseIsSuccessful($host);
        }
    }

    public function testFormPostFromAnotherSiteChangesNothing(): void
    {
        [$transaction, $category, $token] = $this->transactionAndCategory();

        $this->client->request('POST', '/transaction/set-category', ['transactionId' => $transaction->getId(), 'categoryId' => $category->getId(), '_token' => $token], [], self::CROSS_SITE_FORM);

        self::assertResponseStatusCodeSame(403);
        self::assertNull($this->reload($transaction)->getCategory());
    }

    public function testImageFromAnotherSiteDoesNotStartABankFetch(): void
    {
        $account = $this->data->account();

        $this->client->request('GET', '/account/'.$account->getId().'/update-statements', [], [], self::CROSS_SITE_IMAGE);

        self::assertResponseStatusCodeSame(403);
        self::assertSame('Requests from other websites are not accepted.', $this->client->getResponse()->getContent());
    }

    public function testAnotherServerOnLocalhostIsAnotherWebsite(): void
    {
        $this->client->request('POST', '/depot/prices', [], [], ['HTTP_SEC_FETCH_SITE' => 'same-site', 'HTTP_SEC_FETCH_MODE' => 'cors', 'HTTP_SEC_FETCH_DEST' => 'empty']);

        self::assertResponseStatusCodeSame(403);
    }

    public function testLinkFromAnotherSiteOnlyOpensTheStartPage(): void
    {
        $this->client->request('GET', '/transaction?query=rent', [], [], self::CROSS_SITE_LINK);
        self::assertResponseRedirects('/');

        $this->client->request('GET', '/', [], [], self::CROSS_SITE_LINK);
        self::assertResponseIsSuccessful();
    }

    public function testOlderBrowsersAreCheckedByOrigin(): void
    {
        [$transaction, $category, $token] = $this->transactionAndCategory();
        $params = ['transactionId' => $transaction->getId(), 'categoryId' => $category->getId(), '_token' => $token];

        $this->client->request('POST', '/transaction/set-category', $params, [], ['HTTP_ORIGIN' => 'https://evil.example']);
        self::assertResponseStatusCodeSame(403);

        $this->client->request('POST', '/transaction/set-category', $params, [], ['HTTP_ORIGIN' => 'http://localhost', 'HTTP_ACCEPT' => 'text/vnd.turbo-stream.html']);
        self::assertResponseIsSuccessful();
    }

    public function testRequestsFromTheAppAndTypedAddressesWork(): void
    {
        [$transaction, $category, $token] = $this->transactionAndCategory();

        $this->client->request('POST', '/transaction/set-category', ['transactionId' => $transaction->getId(), 'categoryId' => $category->getId(), '_token' => $token], [], ['HTTP_SEC_FETCH_SITE' => 'same-origin', 'HTTP_ORIGIN' => 'http://localhost', 'HTTP_ACCEPT' => 'text/vnd.turbo-stream.html']);
        self::assertResponseIsSuccessful();
        self::assertSame($category->getId(), $this->reload($transaction)->getCategory()->getId());

        $this->client->request('GET', '/transaction', [], [], ['HTTP_SEC_FETCH_SITE' => 'none', 'HTTP_SEC_FETCH_MODE' => 'navigate', 'HTTP_SEC_FETCH_DEST' => 'document']);
        self::assertResponseIsSuccessful();
    }

    public function testSecurityHeadersAreSetAlsoOnRefusals(): void
    {
        $this->client->request('GET', '/');
        $this->assertSecurityHeaders();

        $this->client->request('POST', '/depot/prices', [], [], self::CROSS_SITE_FORM);
        $this->assertSecurityHeaders();
    }

    private function assertSecurityHeaders(): void
    {
        self::assertResponseHeaderSame('Content-Security-Policy', "frame-ancestors 'none'");
        self::assertResponseHeaderSame('X-Frame-Options', 'DENY');
        self::assertResponseHeaderSame('X-Content-Type-Options', 'nosniff');
        self::assertResponseHeaderSame('Referrer-Policy', 'same-origin');
        self::assertResponseHeaderSame('Cross-Origin-Resource-Policy', 'same-origin');
    }

    /**
     * @return array{0: \App\Entity\Transaction, 1: \App\Entity\Category, 2: string}
     */
    private function transactionAndCategory(): array
    {
        $sub = $this->data->subAccount($this->data->account());
        $category = $this->data->category('Guard category');
        $transaction = $this->data->transaction($sub, 'Guard payee', 100);

        return [$transaction, $category, $this->csrfToken('transaction-category')];
    }
}
