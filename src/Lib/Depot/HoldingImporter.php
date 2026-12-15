<?php

namespace App\Lib\Depot;

use App\Config\AssetType;
use App\Entity\Asset;
use App\Entity\HoldingSnapshot;
use App\Entity\SubAccount;
use App\Repository\AssetRepository;
use App\Repository\HoldingSnapshotRepository;
use Doctrine\ORM\EntityManagerInterface;
use Fhp\Model\StatementOfHoldings\Holding;

/**
 * Stores a depot listing from the bank as the snapshot of one day. Assets are created
 * on first sight (by ISIN). Fetching again on the same day replaces that day's snapshot,
 * including positions that were sold in the meantime.
 */
final class HoldingImporter
{
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly AssetRepository $assetRepository,
        private readonly HoldingSnapshotRepository $snapshotRepository,
    ) {
    }

    /**
     * @param Holding[] $holdings
     */
    public function import(array $holdings, SubAccount $subAccount, ?\DateTimeImmutable $day = null): HoldingImportStats
    {
        $day = ($day ?? new \DateTimeImmutable())->setTime(0, 0);
        $now = new \DateTimeImmutable();
        $stats = new HoldingImportStats();

        $holdings = array_filter($holdings, function (Holding $holding) use ($stats): bool {
            $valid = $this->isin($holding) && (float) $holding->getAmount() > 0;
            $stats->skipped += $valid ? 0 : 1;

            return $valid;
        });

        $assets = $this->assetRepository->findByIsins(array_map($this->isin(...), $holdings));
        $existing = [];
        foreach ($this->snapshotRepository->findForDay($subAccount, $day) as $snapshot) {
            $existing[$snapshot->getAsset()->getIsin()] = $snapshot;
        }

        foreach ($holdings as $holding) {
            $isin = $this->isin($holding);
            if (!isset($assets[$isin])) {
                $assets[$isin] = $this->createAsset($holding, $isin);
                ++$stats->newAssets;
            }
            $asset = $assets[$isin];
            if (null === $asset->getWkn() && $holding->getWKN()) {
                $asset->setWkn(trim($holding->getWKN()));
            }
            // created from a booking with the ISIN as placeholder name: the bank's name wins
            if ($asset->getName() === $isin && trim((string) $holding->getName())) {
                $asset->setName(trim($holding->getName()))->setType(AssetType::guess($asset->getName()));
            }

            $snapshot = $existing[$isin] ?? (new HoldingSnapshot())->setSubAccount($subAccount)->setAsset($asset)->setDate($day);
            unset($existing[$isin]);

            $snapshot
                ->setQuantity(self::decimal($holding->getAmount(), 6))
                ->setPrice(self::decimal($holding->getPrice(), 4))
                ->setAcquisitionPrice(self::decimal($holding->getAcquisitionPrice(), 4))
                ->setCurrency($holding->getCurrency() ? strtoupper(trim($holding->getCurrency())) : null)
                ->setValue($this->valueInCents($holding))
                ->setFetchedAt($now);
            $this->entityManager->persist($snapshot);

            ++$stats->positions;
            $stats->value += $snapshot->getValue();
        }

        // Positions in today's earlier snapshot that the bank no longer lists were sold.
        foreach ($existing as $snapshot) {
            $this->entityManager->remove($snapshot);
        }

        $this->entityManager->flush();

        return $stats;
    }

    private function createAsset(Holding $holding, string $isin): Asset
    {
        $name = trim((string) $holding->getName()) ?: $isin;
        $asset = (new Asset())
            ->setIsin($isin)
            ->setWkn($holding->getWKN() ? trim($holding->getWKN()) : null)
            ->setName($name)
            ->setType(AssetType::guess($name));
        $this->entityManager->persist($asset);

        return $asset;
    }

    private function isin(Holding $holding): string
    {
        return strtoupper(trim((string) $holding->getISIN()));
    }

    /**
     * The bank's value if it sent one, otherwise quantity × price.
     */
    private function valueInCents(Holding $holding): int
    {
        $value = $holding->getValue() ?? (float) $holding->getAmount() * (float) $holding->getPrice();

        return (int) round($value * 100);
    }

    /**
     * The library hands out floats; they are stored as fixed-scale decimal strings.
     */
    private static function decimal(?float $number, int $scale): ?string
    {
        return null === $number ? null : number_format($number, $scale, '.', '');
    }
}
