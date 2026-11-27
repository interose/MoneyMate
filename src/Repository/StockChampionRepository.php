<?php

namespace App\Repository;

use App\Entity\StockChampion;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<StockChampion>
 */
class StockChampionRepository extends ServiceEntityRepository
{
    /** Sortable columns, mapped to their DQL expression. */
    public const SORTS = [
        'name' => 's.name',
        'geoPak10' => 's.geoPak10',
        'profitConsistency' => 's.profitConsistency',
        'lossRatio' => 's.lossRatio',
        'dividendYield' => 's.dividendYield',
        'sharePrice' => 's.sharePrice',
        'gd200' => 's.gd200',
        'vsGd200' => 'vsGd200',
        'trend' => 's.trend',
        'comment' => 's.comment',
    ];

    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, StockChampion::class);
    }

    /**
     * @return StockChampion[]
     */
    public function findBySearchAndFilter(
        string $sort = 'name',
        string $sortDirection = 'asc',
        string $query = '',
        ?string $comment = null,
        ?string $trend = null,
        ?string $industry = null,
    ): array {
        $qb = $this->createQueryBuilder('s')
            ->addSelect('CASE WHEN s.gd200 > 0 THEN s.sharePrice / s.gd200 ELSE 0 END AS HIDDEN vsGd200');

        if ('' !== $query) {
            $qb->andWhere('s.name LIKE :query OR s.wkn LIKE :query')->setParameter('query', '%'.$query.'%');
        }
        if ($comment) {
            $qb->andWhere('s.comment = :comment')->setParameter('comment', $comment);
        }
        if ($trend) {
            $qb->andWhere('s.trend = :trend')->setParameter('trend', $trend);
        }
        if ($industry) {
            $qb->andWhere('s.industry = :industry')->setParameter('industry', $industry);
        }

        return $qb
            ->orderBy(self::SORTS[$sort] ?? 's.name', 'desc' === $sortDirection ? 'DESC' : 'ASC')
            ->addOrderBy('s.name', 'ASC')
            ->getQuery()
            ->getResult();
    }

    /**
     * @return array<string,int> number of stocks per value of the given column
     */
    public function countBy(string $field): array
    {
        if (!in_array($field, ['comment', 'trend'], true)) {
            throw new \InvalidArgumentException(sprintf('Cannot count by "%s".', $field));
        }

        $rows = $this->createQueryBuilder('s')
            ->select(sprintf('s.%s AS value, COUNT(s.id) AS total', $field))
            ->groupBy(sprintf('s.%s', $field))
            ->getQuery()
            ->getArrayResult();

        return array_column($rows, 'total', 'value');
    }

    /**
     * @return string[]
     */
    public function findIndustries(): array
    {
        return array_column(
            $this->createQueryBuilder('s')->select('DISTINCT s.industry')->orderBy('s.industry')->getQuery()->getArrayResult(),
            'industry'
        );
    }
}
