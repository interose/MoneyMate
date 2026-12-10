<?php

namespace App\Lib\Depot;

use App\Config\SecurityTransactionType;
use App\Entity\SecurityTransaction;

/**
 * Money-weighted return (IRR, per year) of a position or a whole depot from its bookings and
 * its value today. Only meaningful when the bookings go back to the first buy; callers check
 * that with isComplete().
 */
final class ReturnCalculator
{
    /** Below this span an annualized figure says more about noise than about the investment */
    public const MIN_DAYS = 90;
    /** Recorded buys must cover this share of the bank's cost basis to count as complete */
    private const COMPLETE_SHARE = 0.95;

    /**
     * @param SecurityTransaction[] $bookings ignored ones are skipped
     *
     * @return array{0: \DateTimeImmutable, 1: int}[] cents: negative = paid in, positive = paid out
     */
    public static function cashFlows(array $bookings, int $valueToday, \DateTimeImmutable $today): array
    {
        $flows = [];
        foreach ($bookings as $booking) {
            if ($booking->isIgnored()) {
                continue;
            }
            $sign = SecurityTransactionType::BUY === $booking->getType() ? -1 : 1;
            $flows[] = [$booking->getDate(), $sign * $booking->getAmount()];
        }
        if ($valueToday > 0) {
            $flows[] = [$today, $valueToday];
        }
        usort($flows, static fn (array $a, array $b): int => $a[0] <=> $b[0]);

        return $flows;
    }

    /**
     * Do the recorded buys explain the position? Either they cover the bank's cost basis, or
     * (no cost basis, or nothing held any more) there is at least one buy.
     *
     * @param SecurityTransaction[] $bookings
     */
    public static function isComplete(array $bookings, ?int $costBasis): bool
    {
        $bought = 0;
        foreach ($bookings as $booking) {
            if (!$booking->isIgnored() && SecurityTransactionType::BUY === $booking->getType()) {
                $bought += $booking->getAmount();
            }
        }

        return null === $costBasis || 0 === $costBasis ? $bought > 0 : $bought >= $costBasis * self::COMPLETE_SHARE;
    }

    /**
     * XIRR: the yearly rate at which the cash flows' present value is zero. Bisection, so it
     * never diverges; null without money in and out, or when no rate in -99 % … +1000 % fits.
     *
     * @param array{0: \DateTimeImmutable, 1: int}[] $flows sorted by date
     */
    public static function irr(array $flows): ?float
    {
        $amounts = array_column($flows, 1);
        if ([] === $flows || max($amounts) <= 0 || min($amounts) >= 0) {
            return null;
        }

        $start = $flows[0][0];
        $years = array_map(static fn (array $f): float => $start->diff($f[0])->days / 365.0, $flows);
        $npv = static function (float $rate) use ($amounts, $years): float {
            $sum = 0.0;
            foreach ($amounts as $i => $amount) {
                $sum += $amount / (1 + $rate) ** $years[$i];
            }

            return $sum;
        };

        $low = -0.99;
        $high = 10.0;
        $npvLow = $npv($low);
        if ($npvLow * $npv($high) > 0) {
            return null;
        }
        for ($i = 0; $i < 200 && $high - $low > 1e-7; ++$i) {
            $mid = ($low + $high) / 2;
            $npvMid = $npv($mid);
            if ($npvLow * $npvMid <= 0) {
                $high = $mid;
            } else {
                $low = $mid;
                $npvLow = $npvMid;
            }
        }

        return ($low + $high) / 2;
    }

    /**
     * @param array{0: \DateTimeImmutable, 1: int}[] $flows sorted by date
     */
    public static function spanDays(array $flows): int
    {
        return [] === $flows ? 0 : $flows[0][0]->diff(end($flows)[0])->days;
    }
}
