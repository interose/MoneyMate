<?php

namespace App\Lib\Depot;

use Symfony\Component\Intl\Countries;

/**
 * Countries of assets: ISO 3166-1 alpha-2 codes, the names Yahoo Finance uses and the
 * currency a company of that country is counted under.
 */
final class Country
{
    /** Names that differ from the ICU ones */
    private const ALIASES = [
        'Hong Kong' => 'HK',
        'Macau' => 'MO',
        'Czech Republic' => 'CZ',
        'Turkey' => 'TR',
        'Ivory Coast' => 'CI',
        'Myanmar' => 'MM',
    ];

    private const EURO = ['AT', 'BE', 'BG', 'CY', 'DE', 'EE', 'ES', 'FI', 'FR', 'GR', 'HR', 'IE', 'IT', 'LT', 'LU', 'LV', 'MC', 'MT', 'NL', 'PT', 'SI', 'SK'];

    private const CURRENCIES = [
        'US' => 'USD', 'CA' => 'CAD', 'BR' => 'BRL', 'MX' => 'MXN', 'BM' => 'USD', 'KY' => 'USD', 'PR' => 'USD', 'UY' => 'USD',
        'GB' => 'GBP', 'GG' => 'GBP', 'IM' => 'GBP', 'JE' => 'GBP', 'CH' => 'CHF', 'LI' => 'CHF',
        'DK' => 'DKK', 'SE' => 'SEK', 'NO' => 'NOK', 'IS' => 'ISK', 'PL' => 'PLN', 'CZ' => 'CZK', 'HU' => 'HUF', 'RO' => 'RON', 'TR' => 'TRY',
        'JP' => 'JPY', 'CN' => 'CNY', 'HK' => 'HKD', 'MO' => 'MOP', 'TW' => 'TWD', 'KR' => 'KRW', 'SG' => 'SGD', 'IN' => 'INR', 'ID' => 'IDR', 'TH' => 'THB', 'MY' => 'MYR',
        'AU' => 'AUD', 'NZ' => 'NZD', 'IL' => 'ILS', 'ZA' => 'ZAR', 'AE' => 'AED', 'SA' => 'SAR',
    ];

    /**
     * Code for an English country name ("United States"), null when it is not known.
     */
    public static function fromName(string $name): ?string
    {
        $name = trim($name);

        return self::ALIASES[$name] ?? (array_search($name, Countries::getNames('en'), true) ?: null);
    }

    public static function name(string $code): string
    {
        return array_search($code, self::ALIASES, true) ?: (Countries::exists($code) ? Countries::getName($code, 'en') : $code);
    }

    public static function currency(string $code): ?string
    {
        return in_array($code, self::EURO, true) ? 'EUR' : self::CURRENCIES[$code] ?? null;
    }
}
