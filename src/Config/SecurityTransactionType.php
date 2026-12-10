<?php

namespace App\Config;

/**
 * What a booking on the clearing account did for a depot position.
 */
enum SecurityTransactionType: string
{
    case BUY = 'buy';
    case SELL = 'sell';
    case DIVIDEND = 'dividend';

    public function label(): string
    {
        return match ($this) {
            self::BUY => 'Buy',
            self::SELL => 'Sell',
            self::DIVIDEND => 'Dividend',
        };
    }
}
