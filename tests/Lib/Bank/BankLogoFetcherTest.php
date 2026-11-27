<?php

namespace App\Tests\Lib\Bank;

use App\Lib\Bank\BankLogoFetcher;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

class BankLogoFetcherTest extends TestCase
{
    private string $publicDir;

    protected function setUp(): void
    {
        $this->publicDir = sys_get_temp_dir().'/mm-logo-test-'.uniqid();
    }

    protected function tearDown(): void
    {
        (new Filesystem())->remove($this->publicDir);
    }

    /**
     * @dataProvider websiteProvider
     */
    public function testGuessWebsite(?string $url, ?string $expected): void
    {
        self::assertSame($expected, BankLogoFetcher::guessWebsite($url));
    }

    public static function websiteProvider(): iterable
    {
        yield 'subdomain' => ['https://fints.dkb.de/fints', 'dkb.de'];
        yield 'deep host' => ['https://banking-dkb.s-fints-pt-dkb.de/fints30', 's-fints-pt-dkb.de'];
        yield 'ip address' => ['https://127.0.0.1/fints', null];
        yield 'nothing' => [null, null];
    }

    public function testPrefersTheBiggestAppleTouchIcon(): void
    {
        $requested = [];
        $client = new MockHttpClient(function (string $method, string $url) use (&$requested) {
            $requested[] = $url;

            return match ($url) {
                'https://bank.example/' => new MockResponse('<link rel="icon" sizes="16x16" href="/small.png"><link rel="apple-touch-icon" sizes="180x180" href="touch.png">'),
                'https://bank.example/touch.png' => new MockResponse('PNGDATA', ['response_headers' => ['content-type' => 'image/png']]),
                default => new MockResponse('', ['http_code' => 404]),
            };
        });

        $path = $this->fetcher($client)->fetch('bank.example', 'Example Bank');

        self::assertMatchesRegularExpression('~^/uploads/bank-logos/example-bank-[0-9a-f]{8}\.png$~', $path);
        self::assertSame('PNGDATA', file_get_contents($this->publicDir.$path));
        self::assertSame(['https://bank.example/', 'https://bank.example/touch.png'], $requested);
    }

    public function testFallsBackToFaviconAndSkipsNonImages(): void
    {
        $client = new MockHttpClient(fn (string $method, string $url) => match ($url) {
            'https://bank.example/' => new MockResponse('<html></html>'),
            'https://bank.example/apple-touch-icon.png' => new MockResponse('<html>not found</html>', ['response_headers' => ['content-type' => 'text/html']]),
            'https://bank.example/favicon.ico' => new MockResponse('ICO', ['response_headers' => ['content-type' => 'image/x-icon']]),
            default => new MockResponse('', ['http_code' => 404]),
        });

        self::assertStringEndsWith('.ico', $this->fetcher($client)->fetch('https://bank.example/some/page', 'Bank'));
    }

    public function testReturnsNullWhenNothingIsFound(): void
    {
        $client = new MockHttpClient(fn () => new MockResponse('', ['http_code' => 503]));

        self::assertNull($this->fetcher($client)->fetch('bank.example', 'Bank'));
        self::assertNull($this->fetcher($client)->fetch('ftp://bank.example', 'Bank'));
    }

    private function fetcher(MockHttpClient $client): BankLogoFetcher
    {
        return new BankLogoFetcher($client, new NullLogger(), $this->publicDir);
    }
}
