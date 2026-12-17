<?php

namespace App\Lib\Depot;

use App\Config\AssetType;
use App\Entity\HoldingSnapshot;
use App\Repository\AssetPriceRepository;

/**
 * What the pieces of the last bank listing are worth now: with the latest close when there is one
 * after the day of the listing, otherwise the bank's own value.
 *
 * Closes in EUR are used as they are. Other currencies need no exchange rate: the bank's value
 * moves by the same factor as the close since the day of the listing. That is an estimate, because
 * the bank's price is from the time of the fetch and not from the end of that day.
 */
final class HoldingValuator
{
    public function __construct(private readonly AssetPriceRepository $priceRepository)
    {
    }

    /**
     * @param HoldingSnapshot[] $snapshots one listing (same day)
     *
     * @return array<int, array{value: int, priceDate: ?\DateTimeImmutable}> per asset id; cents, and
     *                                                                       the day of the close (null = bank's value)
     */
    public function valueAll(array $snapshots): array
    {
        if ([] === $snapshots) {
            return [];
        }
        $assets = array_map(static fn (HoldingSnapshot $s) => $s->getAsset(), $snapshots);
        $latest = $this->priceRepository->findLatestCloses($assets);
        $onDay = $this->priceRepository->findClosesOn($assets, reset($snapshots)->getDate());

        $values = [];
        foreach ($snapshots as $snapshot) {
            $id = $snapshot->getAsset()->getId();
            $close = $latest[$id] ?? null;
            $value = $close ? self::value($snapshot, $close['date'], $close['close'], $onDay[$id] ?? null) : null;
            $values[$id] = [
                'value' => $value ?? $snapshot->getValue(),
                'priceDate' => null !== $value ? $close['date'] : null,
            ];
        }

        return $values;
    }

    /**
     * Value in cents at the given close, null when the bank's value has to be used.
     */
    public static function value(HoldingSnapshot $snapshot, \DateTimeImmutable $closeDate, float $close, ?float $closeOnSnapshotDay): ?int
    {
        if ($closeDate->format('Y-m-d') <= $snapshot->getDate()->format('Y-m-d') || $close <= 0) {
            return null;
        }
        $asset = $snapshot->getAsset();
        // bonds are quoted in percent, so quantity × price is not their value
        if ('EUR' === $asset->getPriceCurrency() && AssetType::BOND !== $asset->getType()) {
            return (int) round((float) $snapshot->getQuantity() * $close * 100);
        }

        return $closeOnSnapshotDay > 0 ? (int) round($snapshot->getValue() * $close / $closeOnSnapshotDay) : null;
    }
}
