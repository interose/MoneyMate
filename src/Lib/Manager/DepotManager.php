<?php

namespace App\Lib\Manager;

use App\Config\SubAccountUsage;
use App\Entity\HoldingSnapshot;
use App\Entity\StockChampion;
use App\Entity\SubAccount;
use App\Repository\HoldingSnapshotRepository;
use App\Repository\SecurityTransactionRepository;
use App\Repository\StockChampionRepository;
use App\Repository\SubAccountRepository;

/**
 * Figures of the Depot page: positions from the stored snapshots, buys, sells and dividends
 * from the recognized bookings (no market data yet). "Cost" is quantity × the bank's
 * acquisition price; positions without one count as value but are left out of the gain.
 */
final class DepotManager
{
    public function __construct(
        private readonly SubAccountRepository $subAccountRepository,
        private readonly HoldingSnapshotRepository $snapshotRepository,
        private readonly StockChampionRepository $championRepository,
        private readonly SecurityTransactionRepository $securityTransactionRepository,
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
        $positions = array_map(fn (HoldingSnapshot $s): array => $this->position($s, $total, $champions), $snapshots);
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
        ];
    }

    private function bookings(SubAccount $depot): array
    {
        $all = $this->securityTransactionRepository->sumByType($depot);
        $year = $this->securityTransactionRepository->sumByType($depot, new \DateTimeImmutable('-12 months midnight'));

        return [
            'latest' => $this->securityTransactionRepository->findLatest($depot, 12),
            'count' => $this->securityTransactionRepository->count(['depot' => $depot]),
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
        $cost = null !== $snapshot->getAcquisitionPrice()
            ? (int) round((float) $snapshot->getQuantity() * (float) $snapshot->getAcquisitionPrice() * 100)
            : null;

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
