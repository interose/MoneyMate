<?php

namespace App\Config;

/**
 * What an account of a bank connection is used for.
 */
enum SubAccountUsage: string
{
    /** Transactions are fetched and categorized; one of them is the main account */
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
            self::CHECKING => 'Transactions are fetched and categorized.',
            self::SAVINGS => 'Only the balance is shown.',
            self::DEPOT => 'Holdings are fetched and shown on the Depot page.',
            self::UNUSED => 'Nothing is fetched for this account.',
        };
    }
}
