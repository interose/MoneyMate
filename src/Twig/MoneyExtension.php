<?php

namespace App\Twig;

use Twig\Extension\AbstractExtension;
use Twig\TwigFilter;

/**
 * Formats integer cents for display: 123450|money → "1.234,50 €", -8437|money(true) → "−84,37 €",
 * 365323|money(true) → "+3.653,23 €". Uses the typographic minus so columns line up.
 *
 * Decimal strings (quantities, share prices) keep their significant digits, at least `min`:
 * '12.500000'|decimal → "12,5", '98.4000'|decimal(2) → "98,40".
 */
class MoneyExtension extends AbstractExtension
{
    public function getFilters(): array
    {
        return [
            new TwigFilter('money', [$this, 'money']),
            new TwigFilter('decimal', [$this, 'decimal']),
        ];
    }

    public function money(?int $cents, bool $signed = false): string
    {
        if (null === $cents) {
            return '—';
        }

        $formatted = number_format(abs($cents) / 100, 2, ',', '.').' €';

        if ($cents < 0) {
            return '−'.$formatted;
        }

        return ($signed && $cents > 0 ? '+' : '').$formatted;
    }

    public function decimal(?string $number, int $min = 0): string
    {
        if (null === $number || '' === $number) {
            return '—';
        }

        $fraction = rtrim(explode('.', $number.'.')[1], '0');
        $decimals = max($min, strlen($fraction));
        $formatted = number_format(abs((float) $number), $decimals, ',', '.');

        return (str_starts_with($number, '-') ? '−' : '').$formatted;
    }
}
