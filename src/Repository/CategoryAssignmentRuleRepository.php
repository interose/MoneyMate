<?php

namespace App\Repository;

use App\Entity\CategoryAssignmentRule;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<CategoryAssignmentRule>
 */
class CategoryAssignmentRuleRepository extends ServiceEntityRepository
{
    public const FILTERS = ['simple', 'regex', 'inactive'];

    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, CategoryAssignmentRule::class);
    }

    /**
     * @return CategoryAssignmentRule[] in the order the import evaluates them
     */
    public function findActiveOrdered(): array
    {
        return $this->createQueryBuilder('r')
            ->addSelect('c')
            ->join('r.category', 'c')
            ->where('r.active = true')
            ->orderBy('r.priority', 'ASC')
            ->addOrderBy('r.id', 'ASC')
            ->getQuery()
            ->getResult();
    }

    /**
     * @return CategoryAssignmentRule[]
     */
    public function findBySearch(string $query = '', ?string $filter = null): array
    {
        $qb = $this->createQueryBuilder('r')
            ->addSelect('c', 'g')
            ->join('r.category', 'c')
            ->leftJoin('c.categoryGroup', 'g')
            ->orderBy('r.active', 'DESC')
            ->addOrderBy('r.priority', 'ASC')
            ->addOrderBy('r.name', 'ASC');

        if ('' !== $query) {
            $qb->andWhere('r.name LIKE :query OR r.rule LIKE :query')->setParameter('query', '%'.$query.'%');
        }

        match ($filter) {
            'simple' => $qb->andWhere('r.type = :type')->setParameter('type', CategoryAssignmentRule::TYPE_SIMPLE),
            'regex' => $qb->andWhere('r.type = :type')->setParameter('type', CategoryAssignmentRule::TYPE_REGEX),
            'inactive' => $qb->andWhere('r.active = false'),
            default => null,
        };

        return $qb->getQuery()->getResult();
    }
}
