<?php

namespace App\Lib\Manager;

use App\Config\AssetType;
use App\Lib\Depot\Country;
use App\Lib\Depot\PlanningCalculator;
use App\Lib\Transaction\HouseholdAverage;

/**
 * Goal and projection of a depot from the assumptions in the settings, for the page
 * "Goal & planning" and the goal tile of the Depot page.
 */
final class PlanManager
{
    private const DEFAULT_WITHDRAWAL_RATE = '4.0';
    private const DEFAULT_YEARS = 15;

    public function __construct(
        private readonly SettingsManager $settingsManager,
        private readonly HouseholdAverage $household,
    ) {
    }

    /**
     * Assumptions as stored, with defaults. Without a saving of its own the average of the
     * bookings is used, see build().
     *
     * @return array{gap: ?int, withdrawalRate: string, savings: ?int, targetYear: int} money in cents
     */
    public function getAssumptions(): array
    {
        $gap = $this->settingsManager->get(SettingsManager::SETTING_PLAN_GAP, '');
        $savings = $this->settingsManager->get(SettingsManager::SETTING_PLAN_SAVINGS, '');
        $year = (int) date('Y');

        return [
            'gap' => '' === $gap ? null : (int) $gap,
            'withdrawalRate' => $this->settingsManager->get(SettingsManager::SETTING_PLAN_WITHDRAWAL_RATE) ?: self::DEFAULT_WITHDRAWAL_RATE,
            'savings' => '' === $savings ? null : (int) $savings,
            // a target year that has passed moves on
            'targetYear' => max($year + 1, (int) ($this->settingsManager->get(SettingsManager::SETTING_PLAN_TARGET_YEAR) ?: min($year + self::DEFAULT_YEARS, PlanningCalculator::END_YEAR))),
        ];
    }

    /**
     * @param array{gap: ?int, withdrawalRate: string, savings: ?int, targetYear: int} $assumptions
     */
    public function saveAssumptions(array $assumptions): void
    {
        $this->settingsManager->setMany([
            SettingsManager::SETTING_PLAN_GAP => (string) $assumptions['gap'],
            SettingsManager::SETTING_PLAN_WITHDRAWAL_RATE => $assumptions['withdrawalRate'],
            SettingsManager::SETTING_PLAN_SAVINGS => (string) $assumptions['savings'],
            SettingsManager::SETTING_PLAN_TARGET_YEAR => (string) $assumptions['targetYear'],
        ]);
    }

    /**
     * @param array $depot figures of DepotManager::build()
     *
     * @return array{savings: int, goal: ?int, progress: ?float, neededSavings: ?int, main: array, scenarios: list<array{rate: int, series: array<int, int>, atTarget: int, payout: int, reached: ?int}>}&array<string, mixed>
     *   the assumptions plus the results; goal, progress, neededSavings and reached are null without a monthly gap
     */
    public function build(array $depot): array
    {
        $plan = $this->getAssumptions();
        $plan['savings'] ??= $depot['savedPerMonth'];
        $rate = (float) $plan['withdrawalRate'];
        $year = (int) date('Y');
        $goal = $plan['gap'] ? PlanningCalculator::goal($plan['gap'], $rate) : null;

        $scenarios = [];
        foreach (PlanningCalculator::SCENARIOS as $return) {
            $series = PlanningCalculator::project($depot['value'], $plan['savings'], $return, $year);
            $scenarios[$return] = [
                'rate' => $return,
                'series' => $series,
                'atTarget' => $series[$plan['targetYear']],
                'payout' => PlanningCalculator::payout($series[$plan['targetYear']], $rate),
                'reached' => null === $goal ? null : PlanningCalculator::reachedIn($series, $goal),
            ];
        }

        return $plan + [
            'goal' => $goal,
            'progress' => $goal ? $depot['value'] / $goal * 100 : null,
            'neededSavings' => null === $goal ? null : PlanningCalculator::neededSavings($depot['value'], $goal, PlanningCalculator::MAIN_SCENARIO, $plan['targetYear'] - $year),
            'main' => $scenarios[PlanningCalculator::MAIN_SCENARIO],
            'scenarios' => array_values($scenarios),
        ];
    }

    /**
     * Figures of "Where you stand". Shares in percent, null when there is nothing to compare with.
     *
     * @param array $depot   figures of DepotManager::build()
     * @param int   $savings cents per month
     *
     * @return array{savingRate: ?float, spending: ?int, cash: ?int, bondShare: ?float, usdShare: ?float, ter: ?float, terPerYear: int, terMissing: int}
     */
    public function standing(array $depot, int $savings): array
    {
        $average = $this->household->build();
        $total = $bonds = $stocks = $usd = $funds = 0;
        $costs = 0.0;
        $missing = 0;
        foreach ($depot['positions'] as ['asset' => $asset, 'value' => $value]) {
            $total += $value;
            switch ($asset->getType()) {
                case AssetType::BOND:
                    $bonds += $value;
                    break;
                case AssetType::STOCK:
                    $stocks += $value;
                    if ($asset->getCountry() && 'USD' === Country::currency($asset->getCountry())) {
                        $usd += $value;
                    }
                    break;
                default:
                    if (null === $asset->getTer()) {
                        ++$missing;
                    } else {
                        $funds += $value;
                        $costs += $value * (float) $asset->getTer() / 100;
                    }
            }
        }

        return [
            'savingRate' => ($average['income'] ?? 0) > 0 ? $savings / $average['income'] * 100 : null,
            'spending' => $average['spending'] ?? null,
            'cash' => $this->settingsManager->getMainAccount()?->getCurrentBalance()?->getBalance(),
            'bondShare' => $total > 0 ? $bonds / $total * 100 : null,
            'usdShare' => $stocks > 0 ? $usd / $stocks * 100 : null,
            'ter' => $funds > 0 ? $costs / $funds * 100 : null,
            'terPerYear' => (int) round($costs),
            'terMissing' => $missing,
        ];
    }
}
