<?php

namespace App\Lib\Transaction;

use App\Lib\Manager\SettingsManager;
use App\Repository\CategoryRepository;
use App\Repository\TransactionRepository;

/**
 * The average month on the main account over the last 12 full months (months without bookings
 * don't count). Money put aside is no spending: bookings in categories marked as savings are
 * left out of income and spending.
 */
final class HouseholdAverage
{
    private const MONTHS = 12;

    public function __construct(
        private readonly SettingsManager $settingsManager,
        private readonly TransactionRepository $transactionRepository,
        private readonly CategoryRepository $categoryRepository,
    ) {
    }

    /**
     * Cents per month, null without a main account or bookings on it. "byCategory": debits minus
     * credits per category id, savings categories included.
     *
     * @return array{income: int, spending: int, saved: int, byCategory: array<int, int>}|null
     */
    public function build(): ?array
    {
        $to = new \DateTimeImmutable('first day of this month midnight');
        $from = $to->modify(sprintf('-%d months', self::MONTHS));
        $main = $this->settingsManager->getMainAccount();
        $totals = $main ? $this->transactionRepository->getMonthlyTotals($main, $from, $to) : [];
        if (!$totals) {
            return null;
        }

        $months = count($totals);
        $savings = $this->categoryRepository->getSavingsTotals($main, $from, $to);

        return [
            'income' => intdiv(array_sum(array_column($totals, 'income')) - $savings['credit'], $months),
            'spending' => intdiv(array_sum(array_column($totals, 'spending')) - $savings['debit'], $months),
            'saved' => intdiv($savings['debit'] - $savings['credit'], $months),
            'byCategory' => array_map(
                static fn (array $spent): int => intdiv(array_sum($spent), $months),
                $this->categoryRepository->getSpentByMonth($main, $from, $to),
            ),
        ];
    }
}
