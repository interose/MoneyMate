<?php

namespace App\Repository;

use App\Config\AssetTransactionType;
use App\Entity\Asset;
use App\Entity\AssetTransaction;
use App\Entity\SubAccount;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<AssetTransaction>
 */
class AssetTransactionRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, AssetTransaction::class);
    }

    /**
     * @return AssetTransaction[] newest first; ignored ones only when asked for
     */
    public function findLatest(SubAccount $depot, ?int $limit = null, bool $withIgnored = false): array
    {
        $qb = $this->createQueryBuilder('st')
            ->addSelect('s', 't')
            ->join('st.asset', 's')
            ->leftJoin('st.transaction', 't')
            ->andWhere('st.depot = :depot')
            ->setParameter('depot', $depot)
            ->orderBy('st.date', 'DESC')
            ->addOrderBy('st.id', 'DESC')
            ->setMaxResults($limit);
        if (!$withIgnored) {
            $qb->andWhere('st.ignored = false');
        }

        return $qb->getQuery()->getResult();
    }

    public function countActive(SubAccount $depot): int
    {
        return $this->count(['depot' => $depot, 'ignored' => false]);
    }

    /**
     * @return array<string, int> cents per type value
     */
    public function sumByType(SubAccount $depot, ?\DateTimeImmutable $since = null): array
    {
        $qb = $this->createQueryBuilder('st')
            ->select('st.type AS type', 'SUM(st.amount) AS total', 'COUNT(st.id) AS n')
            ->andWhere('st.depot = :depot')
            ->andWhere('st.ignored = false')
            ->setParameter('depot', $depot)
            ->groupBy('st.type');
        if ($since) {
            $qb->andWhere('st.date >= :since')->setParameter('since', $since->format('Y-m-d'));
        }

        $sums = array_fill_keys(array_map(static fn (AssetTransactionType $t): string => $t->value, AssetTransactionType::cases()), 0);
        foreach ($qb->getQuery()->getArrayResult() as $row) {
            $type = $row['type'] instanceof AssetTransactionType ? $row['type']->value : $row['type'];
            $sums[$type] = (int) $row['total'];
        }

        return $sums;
    }

    /**
     * @return AssetTransaction[] of one position, oldest first, ignored ones included
     */
    public function findForAsset(SubAccount $depot, Asset $asset): array
    {
        return $this->createQueryBuilder('st')
            ->addSelect('t')
            ->leftJoin('st.transaction', 't')
            ->andWhere('st.depot = :depot')
            ->andWhere('st.asset = :asset')
            ->setParameter('depot', $depot)
            ->setParameter('asset', $asset)
            ->orderBy('st.date', 'ASC')
            ->addOrderBy('st.id', 'ASC')
            ->getQuery()
            ->getResult();
    }

    public function findFirstDate(Asset $asset): ?\DateTimeImmutable
    {
        $date = $this->createQueryBuilder('st')
            ->select('MIN(st.date)')
            ->andWhere('st.asset = :asset')
            ->andWhere('st.ignored = false')
            ->setParameter('asset', $asset)
            ->getQuery()
            ->getSingleScalarResult();

        return $date ? new \DateTimeImmutable($date) : null;
    }
}
