<?php

namespace App\Lib\Depot;

use App\Lib\Manager\SettingsManager;
use App\Repository\CategoryGroupRepository;
use App\Repository\CategoryRepository;
use App\Repository\TransactionRepository;

/**
 * How much of the household's spending the dividends pay for: the average month on the main
 * account over the last 12 full months (months without bookings don't count).
 */
final class DividendCoverage
{
    private const MONTHS = 12;

    public function __construct(
        private readonly SettingsManager $settingsManager,
        private readonly TransactionRepository $transactionRepository,
        private readonly CategoryRepository $categoryRepository,
        private readonly CategoryGroupRepository $groupRepository,
    ) {
    }

    /**
     * @param int $dividendsPerYear cents
     *
     * @return array{percent: ?float, spending: ?int, group: ?array{name: string, average: int}}
     *   spending per month in cents; group: the biggest category group the dividends of a month pay for
     */
    public function build(int $dividendsPerYear): array
    {
        $to = new \DateTimeImmutable('first day of this month midnight');
        $from = $to->modify(sprintf('-%d months', self::MONTHS));
        $main = $this->settingsManager->getMainAccount();
        $totals = $main ? $this->transactionRepository->getMonthlyTotals($main, $from, $to) : [];
        $spending = $totals ? intdiv(array_sum(array_column($totals, 'spending')), count($totals)) : 0;
        if ($spending <= 0) {
            return ['percent' => null, 'spending' => null, 'group' => null];
        }

        $spent = $this->categoryRepository->getSpentByMonth($main, $from, $to);
        $perMonth = intdiv($dividendsPerYear, 12);
        $best = null;
        foreach ($this->groupRepository->findAll() as $group) {
            $sum = 0;
            foreach ($group->getCategories() as $category) {
                if (!$category->isDashboardIgnore()) {
                    $sum += array_sum($spent[$category->getId()] ?? []);
                }
            }
            $average = intdiv($sum, count($totals));
            if ($average > 0 && $average <= $perMonth && $average > ($best['average'] ?? 0)) {
                $best = ['name' => $group->getName(), 'average' => $average];
            }
        }

        return ['percent' => $dividendsPerYear / 12 / $spending * 100, 'spending' => $spending, 'group' => $best];
    }
}
