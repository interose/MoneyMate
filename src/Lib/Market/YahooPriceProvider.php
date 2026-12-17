<?php

namespace App\Lib\Market;

use App\Lib\Depot\Country;
use Symfony\Contracts\Cache\CacheInterface;
use Symfony\Contracts\Cache\ItemInterface;
use Symfony\Contracts\HttpClient\Exception\ExceptionInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;

/**
 * Daily closes from Yahoo Finance. This is not an official, documented API: it may change or
 * refuse requests at any time, so every failure ends in a PriceProviderException and the
 * caller carries on with the prices it already has.
 *
 * Search and chart answer plain requests. Requests are spaced out; when Yahoo answers 401/429
 * anyway, the request is repeated once after a pause, then with a browser-like session (the cookie
 * from fc.yahoo.com and the matching "crumb", cached for a few hours) if Yahoo hands one out.
 * Company profiles are only answered with such a session.
 */
final class YahooPriceProvider implements PriceProvider
{
    private const SEARCH = 'https://query2.finance.yahoo.com/v1/finance/search';
    private const CHART = 'https://query1.finance.yahoo.com/v8/finance/chart/';
    private const SUMMARY = 'https://query1.finance.yahoo.com/v10/finance/quoteSummary/';
    private const COOKIE_URL = 'https://fc.yahoo.com';
    private const CRUMB_URL = 'https://query1.finance.yahoo.com/v1/test/getcrumb';
    private const USER_AGENT = 'Mozilla/5.0';
    private const SESSION_KEY = 'yahoo_finance_session';
    private const SESSION_TTL = 6 * 3600;
    /** Pause between two requests and before the one retry after a 429 */
    private const MIN_INTERVAL_US = 400_000;
    private const RETRY_PAUSE_US = 2_000_000;
    /** Yahoo exchange codes, best first: German venues quote in EUR, Xetra has the most volume */
    private const EXCHANGES = ['GER', 'FRA', 'STU', 'MUN', 'DUS', 'BER', 'HAM', 'HAN', 'AMS', 'PAR', 'MIL'];

    private float $lastRequest = 0.0;

    public function __construct(
        private readonly HttpClientInterface $client,
        private readonly CacheInterface $cache,
        private readonly bool $throttle = true,
    ) {
    }

    public function findSymbol(string $isin): ?array
    {
        $data = $this->get(self::SEARCH, ['q' => $isin, 'quotesCount' => 20, 'newsCount' => 0], 'Symbol lookup');

        $quotes = array_filter($data['quotes'] ?? [], static fn ($q): bool => is_array($q) && !empty($q['symbol']) && !empty($q['exchange']));
        if ([] === $quotes) {
            return null;
        }
        usort($quotes, static function (array $a, array $b): int {
            $rank = static fn (array $q): int => false === ($i = array_search($q['exchange'], self::EXCHANGES, true)) ? 99 : $i;

            return $rank($a) <=> $rank($b);
        });

        return ['symbol' => $quotes[0]['symbol'], 'exchange' => $quotes[0]['exchange']];
    }

    public function history(string $symbol, \DateTimeImmutable $from): array
    {
        $data = $this->get(self::CHART.rawurlencode($symbol), ['interval' => '1d', 'period1' => $from->getTimestamp(), 'period2' => time()], 'Prices for '.$symbol);

        $result = $data['chart']['result'][0] ?? null;
        if (!is_array($result)) {
            throw new PriceProviderException(sprintf('No prices for %s: %s', $symbol, $data['chart']['error']['description'] ?? 'empty answer'));
        }

        $timezone = new \DateTimeZone($result['meta']['exchangeTimezoneName'] ?? 'Europe/Berlin');
        $closes = [];
        foreach ($result['timestamp'] ?? [] as $i => $timestamp) {
            $close = $result['indicators']['quote'][0]['close'][$i] ?? null;
            if (null !== $close) {
                $closes[(new \DateTimeImmutable('@'.$timestamp))->setTimezone($timezone)->format('Y-m-d')] = (float) $close;
            }
        }

        return ['currency' => $result['meta']['currency'] ?? null, 'closes' => $closes];
    }

    public function profile(string $symbol): ?array
    {
        foreach ([false, true] as $renew) {
            $session = $this->session($renew);
            $this->pause(self::MIN_INTERVAL_US);
            try {
                $response = $this->client->request('GET', self::SUMMARY.rawurlencode($symbol), [
                    'query' => ['modules' => 'assetProfile', 'crumb' => $session['crumb']],
                    'headers' => ['User-Agent' => self::USER_AGENT, 'Cookie' => $session['cookie']],
                    'timeout' => 15,
                ]);
                $status = $response->getStatusCode();
                if (404 === $status) {
                    return null;
                }
                if (in_array($status, [401, 403], true)) {
                    continue; // the session expired: once more with a new one
                }
                if (429 === $status) {
                    break;
                }
                $profile = $response->toArray()['quoteSummary']['result'][0]['assetProfile'] ?? null;
            } catch (ExceptionInterface $e) {
                throw new PriceProviderException(sprintf('Profile of %s failed: %s', $symbol, $e->getMessage()), 0, $e);
            }

            return is_array($profile) ? [
                'country' => Country::fromName((string) ($profile['country'] ?? '')),
                'sector' => mb_substr(trim((string) ($profile['sector'] ?? '')), 0, 64) ?: null,
            ] : null;
        }

        throw new PriceProviderException(sprintf('Profile of %s failed: Yahoo refuses requests for now (HTTP %d)', $symbol, $status), $status);
    }

    /**
     * @throws PriceProviderException code 429 when Yahoo still refuses after the retry
     */
    private function get(string $url, array $query, string $what): array
    {
        // 1: plain, 2: plain again after a pause, 3: with session
        for ($attempt = 1; $attempt <= 3; ++$attempt) {
            $this->pause($attempt > 1 ? self::RETRY_PAUSE_US : self::MIN_INTERVAL_US);
            $headers = ['User-Agent' => self::USER_AGENT];
            $params = $query;
            if (3 === $attempt) {
                try {
                    $session = $this->session(renew: true);
                } catch (PriceProviderException $e) {
                    break;
                }
                $headers['Cookie'] = $session['cookie'];
                $params['crumb'] = $session['crumb'];
            }
            try {
                $response = $this->client->request('GET', $url, ['query' => $params, 'headers' => $headers, 'timeout' => 15]);
                if (!in_array($response->getStatusCode(), [401, 429], true)) {
                    return $response->toArray();
                }
            } catch (ExceptionInterface $e) {
                throw new PriceProviderException(sprintf('%s failed: %s', $what, $e->getMessage()), 0, $e);
            }
        }

        throw new PriceProviderException(sprintf('%s failed: Yahoo refuses requests for now (HTTP 429)', $what), 429);
    }

    /**
     * @return array{cookie: string, crumb: string}
     */
    private function session(bool $renew): array
    {
        if ($renew) {
            $this->cache->delete(self::SESSION_KEY);
        }

        return $this->cache->get(self::SESSION_KEY, function (ItemInterface $item): array {
            $item->expiresAfter(self::SESSION_TTL);
            try {
                // answers 404, but sets the session cookie
                $headers = $this->client->request('GET', self::COOKIE_URL, [
                    'headers' => ['User-Agent' => self::USER_AGENT],
                    'max_redirects' => 0,
                    'timeout' => 10,
                ])->getHeaders(false);
                $cookie = implode('; ', array_map(static fn (string $c): string => explode(';', $c, 2)[0], $headers['set-cookie'] ?? []));

                if ('' === $cookie) {
                    throw new PriceProviderException('No Yahoo session: fc.yahoo.com sent no cookie');
                }
                $response = $this->client->request('GET', self::CRUMB_URL, [
                    'headers' => ['User-Agent' => self::USER_AGENT, 'Cookie' => $cookie],
                    'timeout' => 10,
                ]);
                $crumb = trim($response->getContent(false));
                $status = $response->getStatusCode();
            } catch (ExceptionInterface $e) {
                throw new PriceProviderException('No Yahoo session: '.$e->getMessage(), 0, $e);
            }
            if (200 !== $status || '' === $crumb || str_contains($crumb, '<') || strlen($crumb) > 64) {
                throw new PriceProviderException(sprintf('No Yahoo session: no crumb received (HTTP %d)', $status), 429 === $status ? 429 : 0);
            }

            return ['cookie' => $cookie, 'crumb' => $crumb];
        });
    }

    private function pause(int $microseconds): void
    {
        if (!$this->throttle) {
            return;
        }
        $wait = (int) ($microseconds - (microtime(true) - $this->lastRequest) * 1_000_000);
        if ($wait > 0) {
            usleep($wait);
        }
        $this->lastRequest = microtime(true);
    }
}
