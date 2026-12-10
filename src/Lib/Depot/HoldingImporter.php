<?php

namespace App\Lib\Depot;

use App\Config\SecurityType;
use App\Entity\HoldingSnapshot;
use App\Entity\Security;
use App\Entity\SubAccount;
use App\Repository\HoldingSnapshotRepository;
use App\Repository\SecurityRepository;
use Doctrine\ORM\EntityManagerInterface;
use Fhp\Model\StatementOfHoldings\Holding;

/**
 * Stores a depot listing from the bank as the snapshot of one day. Securities are created
 * on first sight (by ISIN). Fetching again on the same day replaces that day's snapshot,
 * including positions that were sold in the meantime.
 */
final class HoldingImporter
{
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly SecurityRepository $securityRepository,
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

        $securities = $this->securityRepository->findByIsins(array_map($this->isin(...), $holdings));
        $existing = [];
        foreach ($this->snapshotRepository->findForDay($subAccount, $day) as $snapshot) {
            $existing[$snapshot->getSecurity()->getIsin()] = $snapshot;
        }

        foreach ($holdings as $holding) {
            $isin = $this->isin($holding);
            if (!isset($securities[$isin])) {
                $securities[$isin] = $this->createSecurity($holding, $isin);
                ++$stats->newSecurities;
            }
            $security = $securities[$isin];
            if (null === $security->getWkn() && $holding->getWKN()) {
                $security->setWkn(trim($holding->getWKN()));
            }
            // created from a booking with the ISIN as placeholder name: the bank's name wins
            if ($security->getName() === $isin && trim((string) $holding->getName())) {
                $security->setName(trim($holding->getName()))->setType(SecurityType::guess($security->getName()));
            }

            $snapshot = $existing[$isin] ?? (new HoldingSnapshot())->setSubAccount($subAccount)->setSecurity($security)->setDate($day);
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

    private function createSecurity(Holding $holding, string $isin): Security
    {
        $name = trim((string) $holding->getName()) ?: $isin;
        $security = (new Security())
            ->setIsin($isin)
            ->setWkn($holding->getWKN() ? trim($holding->getWKN()) : null)
            ->setName($name)
            ->setType(SecurityType::guess($name));
        $this->entityManager->persist($security);

        return $security;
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
