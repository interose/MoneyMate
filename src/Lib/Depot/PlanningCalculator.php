<?php

namespace App\Lib\Depot;

/**
 * Arithmetic of the page "Goal & planning": compound growth with a fixed monthly saving. The
 * projections are estimates, so they are calculated in floats and rounded to cents at the end.
 * A year stands for "12 months later", counted from today's value.
 */
final class PlanningCalculator
{
    public const END_YEAR = 2050;

    /** Return per year in percent */
    public const SCENARIOS = [3, 5, 7];

    /** The scenario the headline figures use */
    public const MAIN_SCENARIO = 5;

    /**
     * Capital that pays the monthly gap at the withdrawal rate.
     *
     * @param int   $monthlyGap     cents
     * @param float $withdrawalRate percent per year
     */
    public static function goal(int $monthlyGap, float $withdrawalRate): int
    {
        return (int) round($monthlyGap * 12 / ($withdrawalRate / 100));
    }

    /**
     * Monthly payment a capital allows at the withdrawal rate.
     */
    public static function payout(int $capital, float $withdrawalRate): int
    {
        return (int) round($capital * $withdrawalRate / 100 / 12);
    }

    /**
     * @return array<int, int> value in cents per year, from $startYear (today) to END_YEAR
     */
    public static function project(int $value, int $monthlySavings, float $return, int $startYear): array
    {
        $series = [$startYear => $value];
        $current = (float) $value;
        for ($year = $startYear + 1; $year <= self::END_YEAR; ++$year) {
            for ($month = 0; $month < 12; ++$month) {
                $current = $current * (1 + $return / 1200) + $monthlySavings;
            }
            $series[$year] = (int) round($current);
        }

        return $series;
    }

    /**
     * First year in which the value is at least the goal, null when that is after END_YEAR.
     *
     * @param array<int, int> $series
     */
    public static function reachedIn(array $series, int $goal): ?int
    {
        foreach ($series as $year => $value) {
            if ($value >= $goal) {
                return $year;
            }
        }

        return null;
    }

    /**
     * Cents to save per month to have the goal after $years, 0 when the value grows there by itself.
     */
    public static function neededSavings(int $value, int $goal, float $return, int $years): int
    {
        $rate = $return / 1200;
        $growth = (1 + $rate) ** ($years * 12);
        $missing = $goal - $value * $growth;

        return $missing <= 0 ? 0 : (int) ceil($missing * $rate / ($growth - 1));
    }
}
