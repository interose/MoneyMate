<?php

namespace App\Twig;

use Twig\Extension\AbstractExtension;
use Twig\TwigFilter;

/**
 * Formats integer cents for display: 123450|money → "1.234,50 €", -8437|money(true) → "−84,37 €",
 * 365323|money(true) → "+3.653,23 €". Uses the typographic minus so columns line up.
 */
class MoneyExtension extends AbstractExtension
{
    public function getFilters(): array
    {
        return [
            new TwigFilter('money', [$this, 'money']),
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
}
