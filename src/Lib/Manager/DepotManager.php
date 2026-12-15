<?php

namespace App\Lib\Manager;

use App\Config\SubAccountUsage;
use App\Config\SecurityTransactionType;
use App\Entity\HoldingSnapshot;
use App\Entity\Security;
use App\Entity\SecurityTransaction;
use App\Entity\StockChampion;
use App\Entity\SubAccount;
use App\Lib\Depot\ReturnCalculator;
use App\Lib\Market\PriceUpdater;
use App\Repository\SecurityPriceRepository;
use App\Repository\SecurityRepository;
use App\Repository\HoldingSnapshotRepository;
use App\Repository\SecurityTransactionRepository;
use App\Repository\StockChampionRepository;
use App\Repository\SubAccountRepository;

/**
 * Figures of the Depot page: positions from the stored snapshots, buys, sells and dividends
 * from the recognized bookings (no market data yet). "Cost" is quantity × the bank's
 * acquisition price; positions without one count as value but are left out of the gain.
 *
 * Returns per year (IRR) come from the bookings plus today's value and are only shown when the
 * bookings explain the position (see ReturnCalculator::isComplete) and span at least 90 days.
 */
final class DepotManager
{
    public function __construct(
        private readonly SubAccountRepository $subAccountRepository,
        private readonly HoldingSnapshotRepository $snapshotRepository,
        private readonly StockChampionRepository $championRepository,
        private readonly SecurityTransactionRepository $securityTransactionRepository,
        private readonly SecurityPriceRepository $priceRepository,
        private readonly SecurityRepository $securityRepository,
    ) {
    }

    /**
     * @return SubAccount[]
     */
    public function getDepots(): array
    {
        return $this->subAccountRepository->findBy(['usage' => SubAccountUsage::DEPOT, 'enabled' => true], ['id' => 'ASC']);
    }

    public function build(SubAccount $depot): array
    {
        $date = $this->snapshotRepository->findLatestDate($depot);
        $snapshots = $date ? $this->snapshotRepository->findForDay($depot, $date) : [];
        $champions = $this->champions($snapshots);

        $total = array_sum(array_map(static fn (HoldingSnapshot $s): int => $s->getValue(), $snapshots));
        $bookings = $this->securityTransactionRepository->findLatest($depot);
        $bySecurity = [];
        foreach ($bookings as $booking) {
            $bySecurity[$booking->getSecurity()->getId()][] = $booking;
        }
        $positions = array_map(fn (HoldingSnapshot $s): array => $this->position($s, $total, $champions)
            + $this->returns($bySecurity[$s->getSecurity()->getId()] ?? [], $s->getValue(), $this->cost($s)), $snapshots);
        usort($positions, static fn (array $a, array $b): int => $b['value'] <=> $a['value']);

        $withCost = array_filter($positions, static fn (array $p): bool => null !== $p['cost']);
        $cost = array_sum(array_column($withCost, 'cost'));
        $gain = array_sum(array_column($withCost, 'value')) - $cost;

        $history = $this->snapshotRepository->getValueByDay($depot);
        $previous = array_slice($history, -2, 1, true);

        return [
            'date' => $date,
            'fetchedAt' => $snapshots ? max(array_map(static fn (HoldingSnapshot $s) => $s->getFetchedAt(), $snapshots)) : null,
            'positions' => $positions,
            'value' => $total,
            'cost' => $withCost ? $cost : null,
            'gain' => $withCost ? $gain : null,
            'gainPercent' => $cost > 0 ? $gain / $cost * 100 : null,
            'missingCost' => count($positions) - count($withCost),
            'previousDate' => count($history) > 1 ? new \DateTimeImmutable(array_key_first($previous)) : null,
            'change' => count($history) > 1 ? $total - reset($previous) : null,
            'history' => array_map(static fn (string $day, int $value): array => ['date' => $day, 'value' => $value], array_keys($history), $history),
            'allocation' => $this->allocationByType($positions, $total),
            'bookings' => $this->bookings($depot),
            'returns' => $returns = $this->returns($bookings, $total, $withCost ? $cost : null),
            'benchmark' => $returns['complete'] ? $this->benchmark($bookings, $total) : null,
            'forecast' => $this->dividendForecast($bookings, array_map(static fn (HoldingSnapshot $s): int => $s->getSecurity()->getId(), $snapshots)),
        ];
    }

    /**
     * First booking or snapshot of a security in any depot.
     */
    public function firstActivity(Security $security): ?\DateTimeImmutable
    {
        $dates = array_filter([
            $this->securityTransactionRepository->findFirstDate($security),
            $this->snapshotRepository->findFirstDate($security),
        ]);

        return $dates ? min($dates) : null;
    }

    /**
     * All depots together for the Overview: value of the latest fetch and the change since the
     * fetch day before. Null without any fetched depot.
     *
     * @return array{value: int, change: ?int, previousDate: ?\DateTimeImmutable, date: \DateTimeImmutable}|null
     */
    public function summary(): ?array
    {
        $value = $previous = 0;
        $date = $previousDate = null;
        foreach ($this->getDepots() as $depot) {
            $history = $this->snapshotRepository->getValueByDay($depot);
            if ([] === $history) {
                continue;
            }
            $value += end($history);
            $day = new \DateTimeImmutable(array_key_last($history));
            $date = max($date ?? $day, $day);
            if (count($history) > 1) {
                $previous += array_values($history)[count($history) - 2];
                $before = new \DateTimeImmutable(array_keys($history)[count($history) - 2]);
                $previousDate = max($previousDate ?? $before, $before);
            } else {
                $previous += end($history);
            }
        }

        return null === $date ? null : [
            'value' => $value,
            'change' => $previousDate ? $value - $previous : null,
            'previousDate' => $previousDate,
            'date' => $date,
        ];
    }

    /**
     * Expected dividends of the next 12 months: every dividend of the last 12 months of a
     * position still held, one year later, same amount (an estimate: no announced dates,
     * no change in the number of shares).
     *
     * @param SecurityTransaction[] $bookings active bookings of the depot
     * @param int[]                 $heldIds  security ids in the latest snapshot
     *
     * @return array{upcoming: list<array{date: \DateTimeImmutable, security: Security, amount: int}>, months: list<array{month: \DateTimeImmutable, amount: int}>, total: int}
     */
    private function dividendForecast(array $bookings, array $heldIds): array
    {
        $today = new \DateTimeImmutable('today');
        $since = $today->modify('-12 months');
        $upcoming = [];
        foreach ($bookings as $booking) {
            if (SecurityTransactionType::DIVIDEND === $booking->getType()
                && $booking->getDate() >= $since
                && in_array($booking->getSecurity()->getId(), $heldIds, true)) {
                $date = $booking->getDate()->modify('+1 year');
                if ($date >= $today) {
                    $upcoming[] = ['date' => $date, 'security' => $booking->getSecurity(), 'amount' => $booking->getAmount()];
                }
            }
        }
        usort($upcoming, static fn (array $a, array $b): int => $a['date'] <=> $b['date']);

        $months = [];
        $first = $today->modify('first day of this month');
        for ($i = 0; $i < 12; ++$i) {
            $month = $first->modify(sprintf('+%d months', $i));
            $months[$month->format('Y-m')] = ['month' => $month, 'amount' => 0];
        }
        foreach ($upcoming as $item) {
            $key = $item['date']->format('Y-m');
            if (isset($months[$key])) {
                $months[$key]['amount'] += $item['amount'];
            }
        }

        return [
            'upcoming' => $upcoming,
            'months' => array_values($months),
            'total' => array_sum(array_column($upcoming, 'amount')),
        ];
    }

    /**
     * One position, also one that was sold completely (no value today).
     */
    public function buildPosition(SubAccount $depot, Security $security): array
    {
        $latestDate = $this->snapshotRepository->findLatestDate($depot);
        $snapshot = $this->snapshotRepository->findLatestForSecurity($depot, $security);
        $held = $snapshot && $latestDate && $snapshot->getDate() == $latestDate;
        $bookings = $this->securityTransactionRepository->findForSecurity($depot, $security);
        $active = array_values(array_filter($bookings, static fn (SecurityTransaction $b): bool => !$b->isIgnored()));
        $value = $held ? $snapshot->getValue() : 0;
        $cost = $held ? $this->cost($snapshot) : null;
        $depotValue = $latestDate ? array_sum(array_map(static fn (HoldingSnapshot $s): int => $s->getValue(), $this->snapshotRepository->findForDay($depot, $latestDate))) : 0;

        $dividends = $byYear = [];
        foreach ($active as $booking) {
            if (SecurityTransactionType::DIVIDEND === $booking->getType()) {
                $dividends[] = $booking;
                $year = $booking->getDate()->format('Y');
                $byYear[$year] = ($byYear[$year] ?? 0) + $booking->getAmount();
            }
        }
        $history = $this->snapshotRepository->getValueByDayForSecurity($depot, $security);
        $champion = $security->getWkn() ? $this->championRepository->findOneBy(['wkn' => $security->getWkn()]) : null;
        $returns = $this->returns($active, $value, $cost);
        $first = $returns['firstBooking'] ?? ($history ? new \DateTimeImmutable(array_key_first($history)) : null);
        $prices = $this->priceRepository->getSeries($security, ($first ?? new \DateTimeImmutable('-1 year'))->modify('-30 days'));

        return [
            'security' => $security,
            'held' => $held,
            'snapshot' => $held ? $snapshot : null,
            'value' => $value,
            'cost' => $cost,
            'gain' => null !== $cost ? $value - $cost : null,
            'gainPercent' => $cost ? ($value - $cost) / $cost * 100 : null,
            'weight' => $depotValue > 0 ? $value / $depotValue * 100 : 0.0,
            'dividends' => array_sum(array_map(static fn (SecurityTransaction $b): int => $b->getAmount(), $dividends)),
            'dividendsByYear' => $byYear,
            'firstDividend' => $dividends[0] ?? null,
            'bookings' => array_reverse($bookings),
            'history' => array_map(static fn (string $day, int $v): array => ['date' => $day, 'value' => $v], array_keys($history), $history),
            'champion' => $champion,
            'prices' => array_map(static fn (string $day, float $close): array => ['date' => $day, 'value' => $close], array_keys($prices), $prices),
            'markers' => $this->markers($active, $prices),
            'benchmark' => $returns['complete'] ? $this->benchmark($active, $value) : null,
        ] + $returns;
    }

    /**
     * Buys and sells on the price chart: at the booked price when the pieces are known,
     * otherwise at that day's close.
     *
     * @param SecurityTransaction[] $bookings
     * @param array<string, float>  $prices
     *
     * @return list<array{date: string, value: float, type: string, label: string}>
     */
    private function markers(array $bookings, array $prices): array
    {
        $markers = [];
        foreach ($bookings as $booking) {
            if (SecurityTransactionType::DIVIDEND === $booking->getType()) {
                continue;
            }
            $price = $booking->getQuantity() > 0
                ? $booking->getAmount() / 100 / (float) $booking->getQuantity()
                : self::closeOn($prices, $booking->getDate());
            if (null !== $price) {
                $markers[] = [
                    'date' => $booking->getDate()->format('Y-m-d'),
                    'value' => round($price, 4),
                    'type' => $booking->getType()->value,
                    'label' => $booking->getType()->label().' '.number_format($booking->getAmount() / 100, 2, ',', '.').' €'
                        .($booking->getQuantity() ? ' · '.rtrim(rtrim(number_format((float) $booking->getQuantity(), 6, ',', '.'), '0'), ',').' pcs' : ''),
                ];
            }
        }

        return $markers;
    }

    /**
     * The same money in the benchmark: every buy buys benchmark units at that day's close,
     * every sale and dividend sells them. Null while the benchmark prices don't reach back far enough.
     *
     * @param SecurityTransaction[] $bookings active ones
     *
     * @return array{name: string, value: int, irr: ?float, asOf: \DateTimeImmutable}|null
     */
    private function benchmark(array $bookings, int $value): ?array
    {
        $benchmark = $this->securityRepository->findOneBy(['isin' => PriceUpdater::BENCHMARK_ISIN]);
        $prices = $benchmark ? $this->priceRepository->getSeries($benchmark) : [];
        if ([] === $prices || [] === $bookings) {
            return null;
        }

        $units = 0.0;
        foreach ($bookings as $booking) {
            $close = self::closeOn($prices, $booking->getDate());
            if (null === $close) {
                return null;
            }
            $units += (SecurityTransactionType::BUY === $booking->getType() ? 1 : -1) * $booking->getAmount() / $close;
        }
        $benchmarkValue = (int) round(max(0.0, $units) * end($prices));
        $flows = ReturnCalculator::cashFlows($bookings, $benchmarkValue, new \DateTimeImmutable('today'));
        $irr = ReturnCalculator::spanDays($flows) >= ReturnCalculator::MIN_DAYS ? ReturnCalculator::irr($flows) : null;

        return [
            'name' => 'MSCI World',
            'value' => $benchmarkValue,
            'difference' => $value - $benchmarkValue,
            'irr' => null !== $irr ? $irr * 100 : null,
            'asOf' => new \DateTimeImmutable(array_key_last($prices)),
        ];
    }

    /**
     * Last close on or before the day; null before the first known close.
     *
     * @param array<string, float> $prices per Y-m-d, oldest first
     */
    private static function closeOn(array $prices, \DateTimeImmutable $day): ?float
    {
        $close = null;
        $key = $day->format('Y-m-d');
        foreach ($prices as $date => $price) {
            if ($date > $key) {
                break;
            }
            $close = $price;
        }

        return $close;
    }

    /**
     * IRR and total return from the bookings; reason says why the IRR is missing
     * (incomplete | short | none).
     *
     * @param SecurityTransaction[] $bookings
     *
     * @return array{irr: ?float, irrReason: ?string, complete: bool, totalReturn: ?int, firstBooking: ?\DateTimeImmutable}
     */
    private function returns(array $bookings, int $value, ?int $cost): array
    {
        $bookings = array_values(array_filter($bookings, static fn (SecurityTransaction $b): bool => !$b->isIgnored()));
        $complete = ReturnCalculator::isComplete($bookings, $cost);
        $flows = ReturnCalculator::cashFlows($bookings, $value, new \DateTimeImmutable('today'));
        $irr = $complete && ReturnCalculator::spanDays($flows) >= ReturnCalculator::MIN_DAYS ? ReturnCalculator::irr($flows) : null;
        $reason = match (true) {
            null !== $irr => null,
            [] === $bookings => 'none',
            !$complete => 'incomplete',
            default => 'short',
        };

        return [
            'irr' => null !== $irr ? $irr * 100 : null,
            'irrReason' => $reason,
            'complete' => $complete,
            // value + everything paid out − everything paid in; only sound with complete bookings
            'totalReturn' => $complete ? array_sum(array_column($flows, 1)) : null,
            'firstBooking' => $flows ? $flows[0][0] : null,
        ];
    }

    private function cost(HoldingSnapshot $snapshot): ?int
    {
        return null !== $snapshot->getAcquisitionPrice()
            ? (int) round((float) $snapshot->getQuantity() * (float) $snapshot->getAcquisitionPrice() * 100)
            : null;
    }

    private function bookings(SubAccount $depot): array
    {
        $all = $this->securityTransactionRepository->sumByType($depot);
        $year = $this->securityTransactionRepository->sumByType($depot, new \DateTimeImmutable('-12 months midnight'));

        return [
            'latest' => $this->securityTransactionRepository->findLatest($depot, 12),
            'count' => $this->securityTransactionRepository->countActive($depot),
            'bought' => $all['buy'],
            'sold' => $all['sell'],
            'netInvested' => $all['buy'] - $all['sell'],
            'dividends' => $all['dividend'],
            'dividends12m' => $year['dividend'],
            'clearingAccount' => $depot->getClearingAccount(),
        ];
    }

    /**
     * @param array<string, StockChampion> $champions keyed by WKN
     */
    private function position(HoldingSnapshot $snapshot, int $total, array $champions): array
    {
        $security = $snapshot->getSecurity();
        $value = $snapshot->getValue();
        $cost = $this->cost($snapshot);

        return [
            'security' => $security,
            'quantity' => $snapshot->getQuantity(),
            'price' => $snapshot->getPrice(),
            'acquisitionPrice' => $snapshot->getAcquisitionPrice(),
            'currency' => $snapshot->getCurrency(),
            'value' => $value,
            'cost' => $cost,
            'gain' => null !== $cost ? $value - $cost : null,
            'gainPercent' => $cost ? ($value - $cost) / $cost * 100 : null,
            'weight' => $total > 0 ? $value / $total * 100 : 0.0,
            'champion' => $champions[$security->getWkn()] ?? null,
        ];
    }

    /**
     * @return array<int, array{label: string, value: int, weight: float}> largest first
     */
    private function allocationByType(array $positions, int $total): array
    {
        $groups = [];
        foreach ($positions as $position) {
            $label = $position['security']->getType()->label();
            $groups[$label] = ($groups[$label] ?? 0) + $position['value'];
        }
        arsort($groups);

        return array_map(
            static fn (string $label, int $value): array => ['label' => $label, 'value' => $value, 'weight' => $total > 0 ? $value / $total * 100 : 0.0],
            array_keys($groups),
            $groups,
        );
    }

    /**
     * @param HoldingSnapshot[] $snapshots
     *
     * @return array<string, StockChampion> keyed by WKN
     */
    private function champions(array $snapshots): array
    {
        $wkns = array_filter(array_map(static fn (HoldingSnapshot $s): ?string => $s->getSecurity()->getWkn(), $snapshots));
        $champions = [];
        foreach ($wkns ? $this->championRepository->findBy(['wkn' => array_values($wkns)]) : [] as $champion) {
            $champions[$champion->getWkn()] = $champion;
        }

        return $champions;
    }
}
