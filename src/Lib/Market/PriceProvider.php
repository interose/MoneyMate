<?php

namespace App\Lib\Market;

/**
 * Source of daily closing prices. The only implementation so far is Yahoo Finance; another
 * provider (e.g. EODHD) only has to implement these two methods.
 */
interface PriceProvider
{
    /**
     * The provider's symbol for an ISIN, preferring a German (EUR) listing.
     *
     * @return array{symbol: string, exchange: string}|null
     */
    public function findSymbol(string $isin): ?array;

    /**
     * Daily closes from $from to today.
     *
     * @return array{currency: ?string, closes: array<string, float>} closes per Y-m-d
     *
     * @throws PriceProviderException when the provider can't be reached or knows no such symbol
     */
    public function history(string $symbol, \DateTimeImmutable $from): array;
}
