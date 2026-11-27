<?php

namespace App\Tests\Support;

use Symfony\Component\HttpClient\Response\MockResponse;

/**
 * Mock response factory of the test environment's HttpClient (see services.yaml):
 * no test may fetch anything from the internet (bank logos, Champions CSV).
 */
final class NoNetworkResponseFactory
{
    public function __invoke(string $method, string $url): MockResponse
    {
        return new MockResponse('', ['http_code' => 503]);
    }
}
