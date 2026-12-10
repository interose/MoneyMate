<?php

namespace App\Repository;

use App\Entity\Security;
use App\Entity\SubAccount;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<Security>
 */
class SecurityRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Security::class);
    }

    /**
     * @param string[] $isins
     *
     * @return array<string, Security> keyed by ISIN
     */
    public function findByIsins(array $isins): array
    {
        if ([] === $isins) {
            return [];
        }

        $securities = [];
        foreach ($this->findBy(['isin' => $isins]) as $security) {
            $securities[$security->getIsin()] = $security;
        }

        return $securities;
    }

    /**
     * Securities that were ever in the depot (any snapshot).
     *
     * @return Security[]
     */
    public function findHeldIn(SubAccount $depot): array
    {
        return $this->createQueryBuilder('s')
            ->andWhere('s.id IN (SELECT IDENTITY(h.security) FROM App\\Entity\\HoldingSnapshot h WHERE h.subAccount = :depot)')
            ->setParameter('depot', $depot)
            ->getQuery()
            ->getResult();
    }
}
