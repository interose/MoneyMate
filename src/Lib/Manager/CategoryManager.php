<?php

namespace App\Lib\Manager;

use App\Entity\Category;
use App\Entity\CategoryGroup;
use App\Repository\CategoryGroupRepository;
use App\Repository\CategoryRepository;

/**
 * Figures for the Categories page: spending of the current month against the
 * group budgets, a 6-month average and usage of every category.
 */
final class CategoryManager
{
    /** The 12-bit rainbow (https://iamkate.com/data/12-bit-rainbow/), used for groups and charts */
    public const PALETTE = ['#817', '#a35', '#c66', '#e94', '#ed0', '#9d5', '#4d8', '#2cb', '#0bc', '#09c', '#36b', '#639'];

    private const AVERAGE_MONTHS = 6;

    public function __construct(
        private readonly CategoryGroupRepository $groupRepository,
        private readonly CategoryRepository $categoryRepository,
        private readonly SettingsManager $settingsManager,
    ) {
    }

    /**
     * @return array{
     *     month: \DateTimeImmutable,
     *     groups: list<array{group: CategoryGroup, count: int, spent: int, budget: ?int, average: int}>,
     *     ungrouped: list<Category>,
     *     spent: array<int, int>,
     *     usage: array<int, array{transactions: int, rules: int}>,
     *     totalSpent: int,
     *     totalBudget: int,
     * }
     */
    public function overview(): array
    {
        $month = new \DateTimeImmutable('first day of this month midnight');
        $main = $this->settingsManager->getMainAccount();
        $spentByMonth = null === $main ? [] : $this->categoryRepository->getSpentByMonth(
            $main,
            $month->modify(sprintf('-%d months', self::AVERAGE_MONTHS)),
            $month->modify('+1 month'),
        );
        $current = $month->format('Y-m');

        $spent = [];
        foreach ($spentByMonth as $categoryId => $months) {
            $spent[$categoryId] = $months[$current] ?? 0;
        }

        $groups = [];
        $totalSpent = $totalBudget = 0;
        foreach ($this->groupRepository->findBy([], ['name' => 'ASC']) as $group) {
            $groupSpent = $previous = 0;
            foreach ($group->getCategories() as $category) {
                $groupSpent += $spent[$category->getId()] ?? 0;
                foreach ($spentByMonth[$category->getId()] ?? [] as $key => $amount) {
                    $previous += $key === $current ? 0 : $amount;
                }
            }

            $groups[] = [
                'group' => $group,
                'count' => $group->getCategories()->count(),
                'spent' => $groupSpent,
                'budget' => $group->getBudget(),
                'average' => intdiv($previous, self::AVERAGE_MONTHS),
            ];

            if (null !== $group->getBudget()) {
                $totalSpent += max(0, $groupSpent);
                $totalBudget += $group->getBudget();
            }
        }

        return [
            'month' => $month,
            'groups' => $groups,
            'ungrouped' => $this->categoryRepository->findBy(['categoryGroup' => null], ['name' => 'ASC']),
            'spent' => $spent,
            'usage' => $this->categoryRepository->getUsage(),
            'totalSpent' => $totalSpent,
            'totalBudget' => $totalBudget,
        ];
    }

    /**
     * Next colour of the palette that no group uses yet.
     */
    public function nextColor(): string
    {
        $used = array_map(fn (CategoryGroup $group) => $group->getColor(), $this->groupRepository->findAll());
        $free = array_values(array_diff(self::PALETTE, $used));

        return $free[0] ?? self::PALETTE[count($used) % count(self::PALETTE)];
    }
}
