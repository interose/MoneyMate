<?php

namespace App\Lib\Manager;

use App\Config\AssetTransactionType;
use App\Config\SubAccountUsage;
use App\Entity\Asset;
use App\Entity\AssetTransaction;
use App\Entity\HoldingSnapshot;
use App\Entity\StockChampion;
use App\Entity\SubAccount;
use App\Lib\Depot\DividendCoverage;
use App\Lib\Depot\HoldingValuator;
use App\Lib\Depot\ReturnCalculator;
use App\Lib\Depot\StockComposition;
use App\Lib\Market\PriceUpdater;
use App\Repository\AssetPriceRepository;
use App\Repository\AssetRepository;
use App\Repository\AssetTransactionRepository;
use App\Repository\HoldingSnapshotRepository;
use App\Repository\StockChampionRepository;
use App\Repository\SubAccountRepository;

/**
 * Figures of the Depot page: pieces from the latest snapshot, valued at the latest close
 * (HoldingValuator), buys, sells and dividends from the recognized bookings. "Cost" is
 * quantity × the bank's acquisition price; positions without one count as value but are left
 * out of the gain.
 *
 * Returns per year (IRR) come from the bookings plus today's value and are only shown when the
 * bookings explain the position (see ReturnCalculator::isComplete) and span at least 90 days.
 */
final class DepotManager
{
    /** Calendar years shown in "Dividends per year", the current one included */
    private const DIVIDEND_YEARS = 7;

    /** Sortable columns of the positions table => key of the position row (weight follows the value) */
    public const POSITION_SORTS = [
        'name' => 'name',
        'weight' => 'value',
        'value' => 'value',
        'gain' => 'gain',
        'irr' => 'irr',
        'dividend' => 'dividend',
        'champion' => 'recommendation',
    ];

    public function __construct(
        private readonly SubAccountRepository $subAccountRepository,
        private readonly HoldingSnapshotRepository $snapshotRepository,
        private readonly StockChampionRepository $championRepository,
        private readonly AssetTransactionRepository $assetTransactionRepository,
        private readonly AssetPriceRepository $priceRepository,
        private readonly AssetRepository $assetRepository,
        private readonly HoldingValuator $valuator,
        private readonly DividendCoverage $dividendCoverage,
    ) {
    }

    /**
     * @return SubAccount[]
     */
    public function getDepots(): array
    {
        return $this->subAccountRepository->findBy(['usage' => SubAccountUsage::DEPOT, 'enabled' => true], ['id' => 'ASC']);
    }

    /**
     * @param string $sort key of POSITION_SORTS; only orders "sortedPositions", "positions" stays by value
     * @param string $dir  asc | desc
     */
    public function build(SubAccount $depot, string $sort = 'value', string $dir = 'desc'): array
    {
        $date = $this->snapshotRepository->findLatestDate($depot);
        $snapshots = $date ? $this->snapshotRepository->findForDay($depot, $date) : [];
        $champions = $this->champions($snapshots);

        $values = $this->valuator->valueAll($snapshots);
        $total = array_sum(array_column($values, 'value'));
        $bookings = $this->assetTransactionRepository->findLatest($depot);
        $byAsset = [];
        foreach ($bookings as $booking) {
            $byAsset[$booking->getAsset()->getId()][] = $booking;
        }
        $forecast = $this->dividendForecast($bookings, array_map(static fn (HoldingSnapshot $s): int => $s->getAsset()->getId(), $snapshots));
        $dividends = [];
        foreach ($forecast['upcoming'] as $item) {
            $assetId = $item['asset']->getId();
            $dividends[$assetId] = ($dividends[$assetId] ?? 0) + $item['amount'];
        }
        $positions = array_map(fn (HoldingSnapshot $s): array => $this->position($s, $values[$s->getAsset()->getId()], $total, $champions)
            + ['dividend' => $dividends[$s->getAsset()->getId()] ?? null]
            + $this->returns($byAsset[$s->getAsset()->getId()] ?? [], $values[$s->getAsset()->getId()]['value'], $this->cost($s)), $snapshots);
        usort($positions, static fn (array $a, array $b): int => $b['value'] <=> $a['value']);
        // place by value: keeps the colour of a position when the table is sorted
        foreach ($positions as $rank => $position) {
            $positions[$rank]['rank'] = $rank;
        }

        $withCost = array_filter($positions, static fn (array $p): bool => null !== $p['cost']);
        $cost = array_sum(array_column($withCost, 'cost'));
        $gain = array_sum(array_column($withCost, 'value')) - $cost;

        $priceDate = self::latestPriceDate($values);
        $previous = $this->previousValue($this->snapshotRepository->getValueByDay($depot), null !== $priceDate);

        return [
            'date' => $date,
            'priceDate' => $priceDate,
            'bankValued' => count(array_filter($values, static fn (array $v): bool => null === $v['priceDate'])),
            'positions' => $positions,
            'sortedPositions' => $this->sortPositions($positions, $sort, $dir),
            'value' => $total,
            'cost' => $withCost ? $cost : null,
            'gain' => $withCost ? $gain : null,
            'gainPercent' => $cost > 0 ? $gain / $cost * 100 : null,
            'missingCost' => count($positions) - count($withCost),
            'previousDate' => $previous['date'] ?? null,
            'change' => $previous ? $total - $previous['value'] : null,
            'composition' => StockComposition::build($positions),
            'bookings' => $this->bookings($depot),
            'savedPerMonth' => $this->savedPerMonth($bookings),
            'returns' => $returns = $this->returns($bookings, $total, $withCost ? $cost : null),
            'benchmark' => $returns['complete'] ? $this->benchmark($bookings, $total) : null,
            'forecast' => $forecast,
            'dividends' => $this->dividends($bookings, $forecast['total'], $withCost ? $cost : null),
            'coverage' => $this->dividendCoverage->build($forecast['total']),
        ];
    }

    /**
     * Rows without a value for the column come last in both directions; ties keep the order by value.
     *
     * @param list<array<string, mixed>> $positions ordered by value, largest first
     */
    private function sortPositions(array $positions, string $sort, string $dir): array
    {
        $key = self::POSITION_SORTS[$sort] ?? 'value';
        usort($positions, static function (array $a, array $b) use ($key, $dir): int {
            if (null === $a[$key] || null === $b[$key]) {
                return (null === $a[$key]) <=> (null === $b[$key]);
            }
            $order = is_string($a[$key]) ? strcasecmp($a[$key], $b[$key]) : $a[$key] <=> $b[$key];

            return 'asc' === $dir ? $order : -$order;
        });

        return $positions;
    }

    /**
     * Assets in the latest bank listing of any depot.
     *
     * @return list<Asset>
     */
    public function getHeldAssets(): array
    {
        $assets = [];
        foreach ($this->getDepots() as $depot) {
            $date = $this->snapshotRepository->findLatestDate($depot);
            foreach ($date ? $this->snapshotRepository->findForDay($depot, $date) : [] as $snapshot) {
                $assets[$snapshot->getAsset()->getId()] = $snapshot->getAsset();
            }
        }

        return array_values($assets);
    }

    /**
     * First booking or snapshot of an asset in any depot.
     */
    public function firstActivity(Asset $asset): ?\DateTimeImmutable
    {
        $dates = array_filter([
            $this->assetTransactionRepository->findFirstDate($asset),
            $this->snapshotRepository->findFirstDate($asset),
        ]);

        return $dates ? min($dates) : null;
    }

    /**
     * All depots together for the Overview: current value and the change since the bank listing
     * before (see previousValue). "date" is the day the value is from. Null without any fetched depot.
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
            $listing = new \DateTimeImmutable(array_key_last($history));
            $values = $this->valuator->valueAll($this->snapshotRepository->findForDay($depot, $listing));
            $current = array_sum(array_column($values, 'value'));
            $value += $current;
            $priceDate = self::latestPriceDate($values);
            $day = $priceDate ?? $listing;
            $date = max($date ?? $day, $day);
            $before = $this->previousValue($history, null !== $priceDate);
            $previous += $before['value'] ?? $current;
            if ($before) {
                $previousDate = max($previousDate ?? $before['date'], $before['date']);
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
     * Day of the newest close used, null when every position has the bank's value.
     *
     * @param array<int, array{value: int, priceDate: ?\DateTimeImmutable}> $values
     */
    private static function latestPriceDate(array $values): ?\DateTimeImmutable
    {
        $dates = array_filter(array_column($values, 'priceDate'));

        return $dates ? max($dates) : null;
    }

    /**
     * What the current value is compared with: the last bank listing when there are newer prices,
     * otherwise the listing before it.
     *
     * @param array<string, int> $history bank value per Y-m-d, oldest first
     *
     * @return array{date: \DateTimeImmutable, value: int}|null
     */
    private function previousValue(array $history, bool $priced): ?array
    {
        if (!$priced) {
            array_pop($history);
        }

        return $history ? ['date' => new \DateTimeImmutable(array_key_last($history)), 'value' => end($history)] : null;
    }

    /**
     * Expected dividends of the next 12 months: every dividend of the last 12 months of a
     * position still held, one year later, same amount (an estimate: no announced dates,
     * no change in the number of shares).
     *
     * @param AssetTransaction[] $bookings active bookings of the depot
     * @param int[]                 $heldIds  asset ids in the latest snapshot
     *
     * @return array{upcoming: list<array{date: \DateTimeImmutable, asset: Asset, amount: int}>, total: int}
     */
    private function dividendForecast(array $bookings, array $heldIds): array
    {
        $today = new \DateTimeImmutable('today');
        $since = $today->modify('-12 months');
        $upcoming = [];
        foreach ($bookings as $booking) {
            if (AssetTransactionType::DIVIDEND === $booking->getType()
                && $booking->getDate() >= $since
                && in_array($booking->getAsset()->getId(), $heldIds, true)) {
                $date = $booking->getDate()->modify('+1 year');
                if ($date >= $today) {
                    $upcoming[] = ['date' => $date, 'asset' => $booking->getAsset(), 'amount' => $booking->getAmount()];
                }
            }
        }
        usort($upcoming, static fn (array $a, array $b): int => $a['date'] <=> $b['date']);

        return [
            'upcoming' => $upcoming,
            'total' => array_sum(array_column($upcoming, 'amount')),
        ];
    }

    /**
     * Buys minus sells of the last 12 months per month, 0 when more was sold.
     *
     * @param AssetTransaction[] $bookings active bookings of the depot
     */
    private function savedPerMonth(array $bookings): int
    {
        $since = new \DateTimeImmutable('-12 months midnight');
        $sum = 0;
        foreach ($bookings as $booking) {
            if ($booking->getDate() >= $since) {
                $sum += match ($booking->getType()) {
                    AssetTransactionType::BUY => $booking->getAmount(),
                    AssetTransactionType::SELL => -$booking->getAmount(),
                    default => 0,
                };
            }
        }

        return max(0, intdiv($sum, 12));
    }

    /**
     * Dividends received per calendar year plus the estimate for the next one. The forecast has
     * every recurring payment once, so it stands for any full year.
     *
     * @param AssetTransaction[] $bookings active bookings of the depot
     *
     * @return array{years: list<array{label: string, amount: int, estimate: bool}>, last12Months: int, growth: ?float, yieldOnCost: ?float}
     */
    private function dividends(array $bookings, int $forecast, ?int $cost): array
    {
        $today = new \DateTimeImmutable('today');
        $yearAgo = $today->modify('-12 months');
        $twoYearsAgo = $today->modify('-24 months');
        $byYear = [];
        $last = $before = 0;
        foreach ($bookings as $booking) {
            if (AssetTransactionType::DIVIDEND !== $booking->getType()) {
                continue;
            }
            $year = (int) $booking->getDate()->format('Y');
            $byYear[$year] = ($byYear[$year] ?? 0) + $booking->getAmount();
            if ($booking->getDate() >= $yearAgo) {
                $last += $booking->getAmount();
            } elseif ($booking->getDate() >= $twoYearsAgo) {
                $before += $booking->getAmount();
            }
        }

        $years = [];
        if ($byYear) {
            $current = (int) $today->format('Y');
            for ($year = max(min(array_keys($byYear)), $current - self::DIVIDEND_YEARS + 1); $year <= $current; ++$year) {
                $years[] = ['label' => (string) $year, 'amount' => $byYear[$year] ?? 0, 'estimate' => false];
            }
            $years[] = ['label' => ($current + 1).'e', 'amount' => $forecast, 'estimate' => true];
        }

        return [
            'years' => $years,
            'last12Months' => $last,
            'growth' => $before > 0 ? ($last / $before - 1) * 100 : null,
            'yieldOnCost' => $cost > 0 ? $forecast / $cost * 100 : null,
        ];
    }

    /**
     * One position, also one that was sold completely (no value today).
     */
    public function buildPosition(SubAccount $depot, Asset $asset): array
    {
        $latestDate = $this->snapshotRepository->findLatestDate($depot);
        $snapshot = $this->snapshotRepository->findLatestForAsset($depot, $asset);
        $held = $snapshot && $latestDate && $snapshot->getDate() == $latestDate;
        $bookings = $this->assetTransactionRepository->findForAsset($depot, $asset);
        $active = array_values(array_filter($bookings, static fn (AssetTransaction $b): bool => !$b->isIgnored()));
        $values = $latestDate ? $this->valuator->valueAll($this->snapshotRepository->findForDay($depot, $latestDate)) : [];
        $valuation = $held ? $values[$asset->getId()] : null;
        $value = $valuation['value'] ?? 0;
        $cost = $held ? $this->cost($snapshot) : null;
        $depotValue = array_sum(array_column($values, 'value'));

        $dividends = $byYear = [];
        foreach ($active as $booking) {
            if (AssetTransactionType::DIVIDEND === $booking->getType()) {
                $dividends[] = $booking;
                $year = $booking->getDate()->format('Y');
                $byYear[$year] = ($byYear[$year] ?? 0) + $booking->getAmount();
            }
        }
        $history = $this->snapshotRepository->getValueByDayForAsset($depot, $asset);
        $champion = $asset->getWkn() ? $this->championRepository->findOneBy(['wkn' => $asset->getWkn()]) : null;
        $returns = $this->returns($active, $value, $cost);
        $first = $returns['firstBooking'] ?? ($history ? new \DateTimeImmutable(array_key_first($history)) : null);
        $prices = $this->priceRepository->getSeries($asset, ($first ?? new \DateTimeImmutable('-1 year'))->modify('-30 days'));

        return [
            'asset' => $asset,
            'held' => $held,
            'snapshot' => $held ? $snapshot : null,
            'priceDate' => $valuation['priceDate'] ?? null,
            'value' => $value,
            'cost' => $cost,
            'gain' => null !== $cost ? $value - $cost : null,
            'gainPercent' => $cost ? ($value - $cost) / $cost * 100 : null,
            'weight' => $depotValue > 0 ? $value / $depotValue * 100 : 0.0,
            'dividends' => array_sum(array_map(static fn (AssetTransaction $b): int => $b->getAmount(), $dividends)),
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
     * @param AssetTransaction[] $bookings
     * @param array<string, float>  $prices
     *
     * @return list<array{date: string, value: float, type: string, label: string}>
     */
    private function markers(array $bookings, array $prices): array
    {
        $markers = [];
        foreach ($bookings as $booking) {
            if (AssetTransactionType::DIVIDEND === $booking->getType()) {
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
     * @param AssetTransaction[] $bookings active ones
     *
     * @return array{name: string, value: int, irr: ?float, asOf: \DateTimeImmutable}|null
     */
    private function benchmark(array $bookings, int $value): ?array
    {
        $benchmark = $this->assetRepository->findOneBy(['isin' => PriceUpdater::BENCHMARK_ISIN]);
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
            $units += (AssetTransactionType::BUY === $booking->getType() ? 1 : -1) * $booking->getAmount() / $close;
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
     * @param AssetTransaction[] $bookings
     *
     * @return array{irr: ?float, irrReason: ?string, complete: bool, totalReturn: ?int, firstBooking: ?\DateTimeImmutable}
     */
    private function returns(array $bookings, int $value, ?int $cost): array
    {
        $bookings = array_values(array_filter($bookings, static fn (AssetTransaction $b): bool => !$b->isIgnored()));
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
        return [
            'latest' => $this->assetTransactionRepository->findLatest($depot, 12),
            'count' => $this->assetTransactionRepository->countActive($depot),
            'clearingAccount' => $depot->getClearingAccount(),
        ];
    }

    /**
     * @param array{value: int, priceDate: ?\DateTimeImmutable} $valuation
     * @param array<string, StockChampion>                      $champions keyed by WKN
     */
    private function position(HoldingSnapshot $snapshot, array $valuation, int $total, array $champions): array
    {
        $asset = $snapshot->getAsset();
        $value = $valuation['value'];
        $cost = $this->cost($snapshot);
        $champion = $champions[$asset->getWkn()] ?? null;

        return [
            'asset' => $asset,
            'name' => $asset->getName(),
            'quantity' => $snapshot->getQuantity(),
            'value' => $value,
            'priceDate' => $valuation['priceDate'],
            'cost' => $cost,
            'gain' => null !== $cost ? $value - $cost : null,
            'gainPercent' => $cost ? ($value - $cost) / $cost * 100 : null,
            'weight' => $total > 0 ? $value / $total * 100 : 0.0,
            'recommendation' => $champion?->getComment() ?: null,
        ];
    }

    /**
     * @param HoldingSnapshot[] $snapshots
     *
     * @return array<string, StockChampion> keyed by WKN
     */
    private function champions(array $snapshots): array
    {
        $wkns = array_filter(array_map(static fn (HoldingSnapshot $s): ?string => $s->getAsset()->getWkn(), $snapshots));
        $champions = [];
        foreach ($wkns ? $this->championRepository->findBy(['wkn' => array_values($wkns)]) : [] as $champion) {
            $champions[$champion->getWkn()] = $champion;
        }

        return $champions;
    }
}
