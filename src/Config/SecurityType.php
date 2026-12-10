<?php

namespace App\Config;

/**
 * Asset class of a security. The bank does not deliver it, so it is guessed from the name on import.
 */
enum SecurityType: string
{
    case STOCK = 'stock';
    case ETF = 'etf';
    case FUND = 'fund';
    case BOND = 'bond';

    private const MARKERS = [
        'etf' => ['ETF', 'ETC', 'UCITS', 'ISHARES', 'XTRACKERS', 'VANGUARD', 'AMUNDI', 'LYXOR', 'SPDR', 'WISDOMTREE'],
        'fund' => ['FONDS', 'FUND', 'FUNDS'],
        'bond' => ['ANLEIHE', 'BOND', 'BONDS', 'PFANDBRIEF', 'SCHULDVERSCHREIBUNG'],
    ];

    /**
     * Whole-word match on the bank's name of the security; everything else counts as a stock.
     */
    public static function guess(string $name): self
    {
        $words = preg_split('/[^A-Z0-9]+/', strtoupper($name), -1, PREG_SPLIT_NO_EMPTY) ?: [];

        foreach (self::MARKERS as $type => $markers) {
            if ([] !== array_intersect($markers, $words)) {
                return self::from($type);
            }
        }

        return self::STOCK;
    }

    public function label(): string
    {
        return match ($this) {
            self::STOCK => 'Stock',
            self::ETF => 'ETF',
            self::FUND => 'Fund',
            self::BOND => 'Bond',
        };
    }
}
