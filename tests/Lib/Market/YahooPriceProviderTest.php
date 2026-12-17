<?php

namespace App\Tests\Lib\Market;

use App\Lib\Market\PriceProviderException;
use App\Lib\Market\YahooPriceProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Cache\Adapter\ArrayAdapter;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\JsonMockResponse;
use Symfony\Component\HttpClient\Response\MockResponse;

/**
 * Answers in the shape Yahoo Finance sends them (no network).
 */
class YahooPriceProviderTest extends TestCase
{
    /** @var list<array{0: string, 1: string}> method and URL of every request */
    private array $requests = [];

    public function testPlainRequestWithoutSession(): void
    {
        $provider = $this->provider([new JsonMockResponse(['quotes' => [['symbol' => 'NVD.DE', 'exchange' => 'GER']]])], $sent);

        $provider->findSymbol('US67066G1040');

        self::assertCount(1, $this->requests);
        self::assertStringStartsWith('https://query2.finance.yahoo.com/v1/finance/search', $this->requests[0][1]);
        self::assertStringNotContainsString('crumb', $this->requests[0][1]);
    }

    public function testA429IsRetriedOnceAfterAPause(): void
    {
        $provider = $this->provider([
            new MockResponse('', ['http_code' => 429]),
            new JsonMockResponse(['quotes' => [['symbol' => 'NVD.DE', 'exchange' => 'GER']]]),
        ]);

        self::assertSame('NVD.DE', $provider->findSymbol('US67066G1040')['symbol']);
        self::assertCount(2, $this->requests);
    }

    public function testThirdAttemptUsesACookieAndCrumb(): void
    {
        $provider = $this->provider([
            new MockResponse('', ['http_code' => 429]),
            new MockResponse('', ['http_code' => 429]),
            new MockResponse('', ['http_code' => 404, 'response_headers' => ['set-cookie' => 'A3=session; Expires=Wed, 01 Jan 2027 00:00:00 GMT; Path=/']]),
            new MockResponse('abc123'),
            new JsonMockResponse(['quotes' => [['symbol' => 'NVD.DE', 'exchange' => 'GER']]]),
        ], $sent);

        self::assertSame('NVD.DE', $provider->findSymbol('US67066G1040')['symbol']);
        self::assertSame('https://fc.yahoo.com/', $this->requests[2][1]);
        self::assertStringContainsString('crumb=abc123', $this->requests[4][1]);
        self::assertContains('Cookie: A3=session', $sent[4]);
    }

    public function testStillRefusedIsReportedAsRateLimit(): void
    {
        $provider = $this->provider([
            new MockResponse('', ['http_code' => 429]),
            new MockResponse('', ['http_code' => 429]),
            new MockResponse('', ['http_code' => 404, 'response_headers' => ['set-cookie' => 'A3=session; Path=/']]),
            new MockResponse('', ['http_code' => 429]),
        ]);

        try {
            $provider->findSymbol('US67066G1040');
            self::fail('exception expected');
        } catch (PriceProviderException $e) {
            self::assertSame(429, $e->getCode());
        }
    }

    public function testSymbolPrefersXetra(): void
    {
        $provider = $this->provider([new JsonMockResponse(['quotes' => [
            ['symbol' => 'NVDA', 'exchange' => 'NMS'],
            ['symbol' => 'NVD.F', 'exchange' => 'FRA'],
            ['symbol' => 'NVD.DE', 'exchange' => 'GER'],
        ]])]);

        self::assertSame(['symbol' => 'NVD.DE', 'exchange' => 'GER'], $provider->findSymbol('US67066G1040'));
    }

    public function testUnknownIsinHasNoSymbol(): void
    {
        self::assertNull($this->provider([new JsonMockResponse(['quotes' => []])])->findSymbol('US67066G1040'));
    }

    public function testHistorySkipsDaysWithoutClose(): void
    {
        $provider = $this->provider([new JsonMockResponse(['chart' => ['result' => [[
            'meta' => ['currency' => 'EUR', 'exchangeTimezoneName' => 'Europe/Berlin'],
            'timestamp' => [1765782000, 1765868400, 1765954800],
            'indicators' => ['quote' => [['close' => [170.5, null, 172.25]]]],
        ]], 'error' => null]])]);

        $history = $provider->history('NVD.DE', new \DateTimeImmutable('2025-12-01'));

        self::assertSame('EUR', $history['currency']);
        self::assertSame(['2025-12-15' => 170.5, '2025-12-17' => 172.25], $history['closes']);
    }

    public function testUnknownSymbolIsAnError(): void
    {
        $provider = $this->provider([new JsonMockResponse(['chart' => ['result' => null, 'error' => ['code' => 'Not Found', 'description' => 'No data found']]])]);

        $this->expectException(PriceProviderException::class);
        $this->expectExceptionMessage('No data found');
        $provider->history('XXX.DE', new \DateTimeImmutable('-1 month'));
    }

    public function testProfileWithSessionMapsTheCountry(): void
    {
        $provider = $this->provider([
            ...$this->session(),
            new JsonMockResponse(['quoteSummary' => ['result' => [['assetProfile' => ['country' => 'United States', 'sector' => 'Technology', 'industry' => 'Semiconductors']]], 'error' => null]]),
            new JsonMockResponse(['quoteSummary' => ['result' => [['assetProfile' => ['country' => 'Atlantis']]], 'error' => null]]),
            new MockResponse('{"quoteSummary":{"result":null,"error":{"code":"Not Found"}}}', ['http_code' => 404]),
        ], $sent);

        self::assertSame(['country' => 'US', 'sector' => 'Technology'], $provider->profile('NVDA'));
        self::assertStringContainsString('/quoteSummary/NVDA?modules=assetProfile&crumb=abc123', $this->requests[2][1]);
        self::assertContains('Cookie: A3=session', $sent[2]);
        self::assertSame(['country' => null, 'sector' => null], $provider->profile('XXX'), 'the session is reused, an unknown country stays empty');
        self::assertNull($provider->profile('NONE'));
        self::assertCount(5, $this->requests);
    }

    public function testProfileRenewsAnExpiredSessionOnceThenGivesUp(): void
    {
        $denied = static fn () => new MockResponse('', ['http_code' => 401]);
        $provider = $this->provider([...$this->session(), $denied(), ...$this->session(), $denied()]);

        $this->expectException(PriceProviderException::class);
        $this->expectExceptionMessage('HTTP 401');
        $provider->profile('NVDA');
    }

    /**
     * @return MockResponse[]
     */
    private function session(): array
    {
        return [new MockResponse('', ['http_code' => 404, 'response_headers' => ['set-cookie' => 'A3=session; Path=/']]), new MockResponse('abc123')];
    }

    /**
     * @param MockResponse[] $responses in the order of the requests
     */
    private function provider(array $responses, ?array &$sentHeaders = null): YahooPriceProvider
    {
        $queue = $responses;
        $sentHeaders = [];
        $client = new MockHttpClient(function (string $method, string $url, array $options) use (&$queue, &$sentHeaders): MockResponse {
            $this->requests[] = [$method, $url];
            $sentHeaders[] = $options['headers'] ?? [];

            return array_shift($queue);
        });

        return new YahooPriceProvider($client, new ArrayAdapter(), throttle: false);
    }
}
