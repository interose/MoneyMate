<?php

namespace App\Config;

/**
 * What an account of a bank connection is used for.
 */
enum SubAccountUsage: string
{
    /** Girokonto: the main account feeds Transactions and Overview; others serve as clearing accounts of depots */
    case CHECKING = 'checking';
    /** Balance only */
    case SAVINGS = 'savings';
    /** Holdings are fetched as daily snapshots and shown on the Depot page */
    case DEPOT = 'depot';
    /** Not imported */
    case UNUSED = 'unused';

    public function label(): string
    {
        return match ($this) {
            self::CHECKING => 'Girokonto',
            self::SAVINGS => 'Savings',
            self::DEPOT => 'Depot',
            self::UNUSED => 'Not used',
        };
    }

    public function hint(): string
    {
        return match ($this) {
            self::CHECKING => 'The main account feeds Transactions and Overview; another Girokonto can be the clearing account of a depot.',
            self::SAVINGS => 'Only the balance is shown.',
            self::DEPOT => 'Holdings are fetched and shown on the Depot page.',
            self::UNUSED => 'Nothing is fetched for this account.',
        };
    }
}
