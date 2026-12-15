<?php

namespace App\Lib\Manager;

use App\Entity\SubAccount;
use App\Repository\CategoryGroupRepository;
use App\Repository\CategoryRepository;
use App\Repository\TransactionRepository;

/**
 * Figures of the Overview page for one month (main account only): KPIs against the previous month,
 * a 12-month trend, spending per category group and the biggest items.
 */
final class OverviewManager
{
    private const TREND_MONTHS = 12;

    public function __construct(
        private readonly TransactionRepository $transactionRepository,
        private readonly CategoryRepository $categoryRepository,
        private readonly CategoryGroupRepository $groupRepository,
        private readonly SettingsManager $settingsManager,
        private readonly DepotManager $depotManager,
    ) {
    }

    public function build(\DateTimeImmutable $month): array
    {
        $month = $month->modify('first day of this month midnight');
        $next = $month->modify('+1 month');
        $previous = $month->modify('-1 month');
        $trendStart = $month->modify(sprintf('-%d months', self::TREND_MONTHS - 1));

        $main = $this->settingsManager->getMainAccount();
        $totals = $main ? $this->transactionRepository->getMonthlyTotals($main, $trendStart, $next) : [];
        $current = $totals[$month->format('Y-m')] ?? ['income' => 0, 'spending' => 0];
        $before = $totals[$previous->format('Y-m')] ?? ['income' => 0, 'spending' => 0];

        return [
            'month' => $month,
            'previous' => $previous,
            'isCurrentMonth' => $month->format('Y-m') === (new \DateTimeImmutable())->format('Y-m'),
            'income' => $current['income'],
            'spending' => $current['spending'],
            'net' => $current['income'] - $current['spending'],
            'previousIncome' => $before['income'],
            'previousSpending' => $before['spending'],
            'balance' => $this->mainBalance(),
            'depot' => $this->depotManager->summary(),
            'trend' => $this->trend($trendStart, $totals),
            'groups' => $this->groups($main, $month, $next),
            'uncategorized' => $main ? $this->transactionRepository->getUncategorized($main, $month, $next) : ['count' => 0, 'spent' => 0],
            'largest' => $main ? $this->transactionRepository->findLargestExpenses($main, $month, $next) : [],
            'fixedCosts' => $main ? $this->transactionRepository->findFixedCosts($main, $month, $next) : [],
        ];
    }

    /**
     * @param array<string, array{income: int, spending: int}> $totals
     */
    private function trend(\DateTimeImmutable $start, array $totals): array
    {
        $months = [];
        for ($i = 0; $i < self::TREND_MONTHS; ++$i) {
            $date = $start->modify(sprintf('+%d months', $i));
            $months[] = ['date' => $date] + ($totals[$date->format('Y-m')] ?? ['income' => 0, 'spending' => 0]);
        }

        $withData = array_filter($months, fn (array $m) => $m['income'] > 0 || $m['spending'] > 0);
        $best = null;
        foreach ($withData as $m) {
            if (null === $best || $m['income'] - $m['spending'] > $best['income'] - $best['spending']) {
                $best = $m;
            }
        }
        $count = max(1, count($withData));

        return [
            'months' => $months,
            'averageSpending' => intdiv(array_sum(array_column($withData, 'spending')), $count),
            'averageSaved' => intdiv(array_sum(array_column($withData, 'income')) - array_sum(array_column($withData, 'spending')), $count),
            'best' => $best['date'] ?? null,
        ];
    }

    /**
     * Spending of the groups shown on the Overview, biggest first.
     */
    private function groups(?SubAccount $main, \DateTimeImmutable $month, \DateTimeImmutable $next): array
    {
        $spent = $main ? $this->categoryRepository->getSpentByMonth($main, $month, $next) : [];
        $key = $month->format('Y-m');

        $groups = [];
        foreach ($this->groupRepository->findBy(['showOnOverview' => true]) as $group) {
            $sum = 0;
            foreach ($group->getCategories() as $category) {
                if (!$category->isDashboardIgnore()) {
                    $sum += $spent[$category->getId()][$key] ?? 0;
                }
            }
            if ($sum > 0 || $group->getBudget()) {
                $groups[] = ['group' => $group, 'spent' => max(0, $sum), 'budget' => $group->getBudget()];
            }
        }
        usort($groups, fn (array $a, array $b) => $b['spent'] <=> $a['spent']);

        return $groups;
    }

    private function mainBalance(): ?int
    {
        return $this->settingsManager->getMainAccount()?->getCurrentBalance()?->getBalance();
    }
}
