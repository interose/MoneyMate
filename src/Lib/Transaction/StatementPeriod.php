<?php

namespace App\Lib\Transaction;

use App\Entity\SubAccount;
use App\Repository\TransactionRepository;

/**
 * Decides how far back statements are fetched.
 */
final class StatementPeriod
{
    public const DEFAULT_DAYS = 90;
    /** Bookings can arrive late, so the fetch overlaps the newest stored one; duplicates are skipped on import. */
    public const OVERLAP_DAYS = 7;

    public function __construct(
        private readonly TransactionRepository $transactionRepository,
    ) {
    }

    /**
     * At least the last 90 days, and further back if the newest stored booking is older than that.
     */
    public function getStart(SubAccount $subAccount): \DateTimeImmutable
    {
        $default = new \DateTimeImmutable(sprintf('today -%d days', self::DEFAULT_DAYS));
        $latest = $this->transactionRepository->findLatestBookingDate($subAccount);

        return null === $latest ? $default : min($default, $latest->modify(sprintf('-%d days', self::OVERLAP_DAYS)));
    }
}
