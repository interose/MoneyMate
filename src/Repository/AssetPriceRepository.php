<?php

namespace App\Repository;

use App\Entity\Asset;
use App\Entity\AssetPrice;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<AssetPrice>
 */
class AssetPriceRepository extends ServiceEntityRepository
{
    private const INSERT_CHUNK = 500;

    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, AssetPrice::class);
    }

    public function findLatestDate(Asset $asset): ?\DateTimeImmutable
    {
        $date = $this->createQueryBuilder('p')
            ->select('MAX(p.date)')
            ->andWhere('p.asset = :asset')
            ->setParameter('asset', $asset)
            ->getQuery()
            ->getSingleScalarResult();

        return $date ? new \DateTimeImmutable($date) : null;
    }

    /**
     * @param Asset[] $assets
     *
     * @return array<int, array{date: \DateTimeImmutable, close: float}> per asset id
     */
    public function findLatestCloses(array $assets): array
    {
        $rows = $this->createQueryBuilder('p')
            ->select('IDENTITY(p.asset) AS asset', 'p.date AS day', 'p.close AS close')
            ->andWhere('p.asset IN (:assets)')
            ->andWhere('p.date = (SELECT MAX(q.date) FROM '.AssetPrice::class.' q WHERE q.asset = p.asset)')
            ->setParameter('assets', $assets)
            ->getQuery()
            ->getArrayResult();

        $closes = [];
        foreach ($rows as $row) {
            $closes[(int) $row['asset']] = ['date' => $row['day'], 'close' => (float) $row['close']];
        }

        return $closes;
    }

    /**
     * @param Asset[] $assets
     *
     * @return array<int, float> per asset id; assets without a close on that day are missing
     */
    public function findClosesOn(array $assets, \DateTimeImmutable $day): array
    {
        $rows = $this->createQueryBuilder('p')
            ->select('IDENTITY(p.asset) AS asset', 'p.close AS close')
            ->andWhere('p.asset IN (:assets)')
            ->andWhere('p.date = :day')
            ->setParameter('assets', $assets)
            ->setParameter('day', $day->format('Y-m-d'))
            ->getQuery()
            ->getArrayResult();

        return array_map('floatval', array_column($rows, 'close', 'asset'));
    }

    /**
     * @return array<string, float> close per Y-m-d, oldest first
     */
    public function getSeries(Asset $asset, ?\DateTimeImmutable $from = null): array
    {
        $qb = $this->createQueryBuilder('p')
            ->select('p.date AS day', 'p.close AS close')
            ->andWhere('p.asset = :asset')
            ->setParameter('asset', $asset)
            ->orderBy('p.date', 'ASC');
        if ($from) {
            $qb->andWhere('p.date >= :from')->setParameter('from', $from->format('Y-m-d'));
        }

        $series = [];
        foreach ($qb->getQuery()->getArrayResult() as $row) {
            $series[$row['day']->format('Y-m-d')] = (float) $row['close'];
        }

        return $series;
    }

    /**
     * Stores closes, replacing the days in their range. Plain SQL in chunks instead of one
     * entity per day: a first load brings years of closes for dozens of assets.
     *
     * @param array<string, float> $closes per Y-m-d
     */
    public function store(Asset $asset, array $closes): int
    {
        if ([] === $closes) {
            return 0;
        }
        ksort($closes);
        $connection = $this->getEntityManager()->getConnection();
        $connection->transactional(function () use ($connection, $asset, $closes): void {
            $connection->executeStatement(
                'DELETE FROM asset_price WHERE asset_id = ? AND price_date BETWEEN ? AND ?',
                [$asset->getId(), array_key_first($closes), array_key_last($closes)],
            );
            foreach (array_chunk($closes, self::INSERT_CHUNK, true) as $chunk) {
                $params = [];
                foreach ($chunk as $day => $close) {
                    array_push($params, $asset->getId(), $day, number_format($close, 4, '.', ''));
                }
                $connection->executeStatement(
                    'INSERT INTO asset_price (asset_id, price_date, close) VALUES '.implode(', ', array_fill(0, count($chunk), '(?, ?, ?)')),
                    $params,
                );
            }
        });

        return count($closes);
    }

    public function removeFor(Asset $asset): void
    {
        $this->getEntityManager()->getConnection()->executeStatement('DELETE FROM asset_price WHERE asset_id = ?', [$asset->getId()]);
    }
}
