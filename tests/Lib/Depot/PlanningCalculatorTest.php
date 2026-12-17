<?php

namespace App\Tests\Lib\Depot;

use App\Lib\Depot\PlanningCalculator;
use PHPUnit\Framework\TestCase;

class PlanningCalculatorTest extends TestCase
{
    private const VALUE = 4798852;
    private const SAVINGS = 50000;

    public function testGoalAndPayoutAreInverse(): void
    {
        self::assertSame(24000000, PlanningCalculator::goal(80000, 4.0));
        self::assertSame(80000, PlanningCalculator::payout(24000000, 4.0));
    }

    public function testProjectionReachesTheGoal(): void
    {
        $reached = [];
        foreach (PlanningCalculator::SCENARIOS as $return) {
            $series = PlanningCalculator::project(self::VALUE, self::SAVINGS, $return, 2026);
            self::assertSame(self::VALUE, $series[2026]);
            self::assertSame(PlanningCalculator::END_YEAR, array_key_last($series));
            $reached[$return] = PlanningCalculator::reachedIn($series, 24000000);
        }

        self::assertSame(2042, $reached[5]);
        self::assertGreaterThan(2042, $reached[3]);
        self::assertLessThan(2042, $reached[7]);
    }

    public function testUnreachableGoal(): void
    {
        self::assertNull(PlanningCalculator::reachedIn(PlanningCalculator::project(100000, 0, 3, 2026), 24000000));
    }

    public function testNeededSavingsHitTheGoalInTheTargetYear(): void
    {
        $needed = PlanningCalculator::neededSavings(self::VALUE, 24000000, 5, 14);

        self::assertGreaterThanOrEqual(24000000, PlanningCalculator::project(self::VALUE, $needed, 5, 2026)[2040]);
        self::assertLessThan(24000000, PlanningCalculator::project(self::VALUE, $needed - 100, 5, 2026)[2040]);
        self::assertSame(0, PlanningCalculator::neededSavings(24000000, 24000000, 5, 14));
    }
}
