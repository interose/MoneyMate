<?php

namespace App\Repository;

use App\Entity\HoldingSnapshot;
use App\Entity\Security;
use App\Entity\SubAccount;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<HoldingSnapshot>
 */
class HoldingSnapshotRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, HoldingSnapshot::class);
    }

    /**
     * @return HoldingSnapshot[]
     */
    public function findForDay(SubAccount $subAccount, \DateTimeImmutable $date): array
    {
        return $this->createQueryBuilder('h')
            ->addSelect('s')
            ->join('h.security', 's')
            ->andWhere('h.subAccount = :subAccount')
            ->andWhere('h.date = :date')
            ->setParameter('subAccount', $subAccount)
            ->setParameter('date', $date->format('Y-m-d'))
            ->getQuery()
            ->getResult();
    }

    public function findLatestDate(SubAccount $subAccount): ?\DateTimeImmutable
    {
        $date = $this->createQueryBuilder('h')
            ->select('MAX(h.date)')
            ->andWhere('h.subAccount = :subAccount')
            ->setParameter('subAccount', $subAccount)
            ->getQuery()
            ->getSingleScalarResult();

        return $date ? new \DateTimeImmutable($date) : null;
    }

    /**
     * Depot value per day.
     *
     * @return array<string, int> cents, keyed by Y-m-d, oldest first
     */
    public function getValueByDay(SubAccount $subAccount): array
    {
        $rows = $this->createQueryBuilder('h')
            ->select('h.date AS day', 'SUM(h.value) AS total')
            ->andWhere('h.subAccount = :subAccount')
            ->setParameter('subAccount', $subAccount)
            ->groupBy('h.date')
            ->orderBy('h.date', 'ASC')
            ->getQuery()
            ->getArrayResult();

        $values = [];
        foreach ($rows as $row) {
            $values[$row['day']->format('Y-m-d')] = (int) $row['total'];
        }

        return $values;
    }

    public function findLatestForSecurity(SubAccount $subAccount, Security $security): ?HoldingSnapshot
    {
        return $this->findOneBy(['subAccount' => $subAccount, 'security' => $security], ['date' => 'DESC']);
    }

    /**
     * Value of one position per day.
     *
     * @return array<string, int> cents, keyed by Y-m-d, oldest first
     */
    public function getValueByDayForSecurity(SubAccount $subAccount, Security $security): array
    {
        $values = [];
        foreach ($this->findBy(['subAccount' => $subAccount, 'security' => $security], ['date' => 'ASC']) as $snapshot) {
            $values[$snapshot->getDate()->format('Y-m-d')] = $snapshot->getValue();
        }

        return $values;
    }

    public function findFirstDate(Security $security): ?\DateTimeImmutable
    {
        $date = $this->createQueryBuilder('h')
            ->select('MIN(h.date)')
            ->andWhere('h.security = :security')
            ->setParameter('security', $security)
            ->getQuery()
            ->getSingleScalarResult();

        return $date ? new \DateTimeImmutable($date) : null;
    }
}
