<?php

namespace App\Lib\Depot;

use App\Lib\Transaction\HouseholdAverage;
use App\Repository\CategoryGroupRepository;

/**
 * How much of the household's average spending (see HouseholdAverage) the dividends pay for.
 */
final class DividendCoverage
{
    public function __construct(
        private readonly HouseholdAverage $household,
        private readonly CategoryGroupRepository $groupRepository,
    ) {
    }

    /**
     * @param int $dividendsPerYear cents
     *
     * @return array{percent: ?float, spending: ?int, saved: int, group: ?array{name: string, average: int}}
     *   spending and saved per month in cents; group: the biggest category group the dividends of a month pay for
     */
    public function build(int $dividendsPerYear): array
    {
        $average = $this->household->build();
        $saved = $average['saved'] ?? 0;
        $spending = $average['spending'] ?? 0;
        if ($spending <= 0) {
            return ['percent' => null, 'spending' => null, 'saved' => $saved, 'group' => null];
        }

        $perMonth = intdiv($dividendsPerYear, 12);
        $best = null;
        foreach ($this->groupRepository->findAll() as $group) {
            $sum = 0;
            foreach ($group->getCategories() as $category) {
                if (!$category->isDashboardIgnore() && !$category->isSavings()) {
                    $sum += $average['byCategory'][$category->getId()] ?? 0;
                }
            }
            if ($sum > 0 && $sum <= $perMonth && $sum > ($best['average'] ?? 0)) {
                $best = ['name' => $group->getName(), 'average' => $sum];
            }
        }

        return ['percent' => $dividendsPerYear / 12 / $spending * 100, 'spending' => $spending, 'saved' => $saved, 'group' => $best];
    }
}
