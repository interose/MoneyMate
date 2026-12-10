<?php

namespace App\Repository;

use App\Config\SecurityTransactionType;
use App\Entity\SecurityTransaction;
use App\Entity\SubAccount;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<SecurityTransaction>
 */
class SecurityTransactionRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, SecurityTransaction::class);
    }

    /**
     * @return SecurityTransaction[] newest first
     */
    public function findLatest(SubAccount $depot, int $limit): array
    {
        return $this->createQueryBuilder('st')
            ->addSelect('s', 't')
            ->join('st.security', 's')
            ->leftJoin('st.transaction', 't')
            ->andWhere('st.depot = :depot')
            ->setParameter('depot', $depot)
            ->orderBy('st.date', 'DESC')
            ->addOrderBy('st.id', 'DESC')
            ->setMaxResults($limit)
            ->getQuery()
            ->getResult();
    }

    /**
     * @return array<string, int> cents per type value
     */
    public function sumByType(SubAccount $depot, ?\DateTimeImmutable $since = null): array
    {
        $qb = $this->createQueryBuilder('st')
            ->select('st.type AS type', 'SUM(st.amount) AS total', 'COUNT(st.id) AS n')
            ->andWhere('st.depot = :depot')
            ->setParameter('depot', $depot)
            ->groupBy('st.type');
        if ($since) {
            $qb->andWhere('st.date >= :since')->setParameter('since', $since->format('Y-m-d'));
        }

        $sums = array_fill_keys(array_map(static fn (SecurityTransactionType $t): string => $t->value, SecurityTransactionType::cases()), 0);
        foreach ($qb->getQuery()->getArrayResult() as $row) {
            $type = $row['type'] instanceof SecurityTransactionType ? $row['type']->value : $row['type'];
            $sums[$type] = (int) $row['total'];
        }

        return $sums;
    }
}
