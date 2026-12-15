<?php

namespace App\Repository;

use App\Entity\Asset;
use App\Entity\SubAccount;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<Asset>
 */
class AssetRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Asset::class);
    }

    /**
     * @param string[] $isins
     *
     * @return array<string, Asset> keyed by ISIN
     */
    public function findByIsins(array $isins): array
    {
        if ([] === $isins) {
            return [];
        }

        $assets = [];
        foreach ($this->findBy(['isin' => $isins]) as $asset) {
            $assets[$asset->getIsin()] = $asset;
        }

        return $assets;
    }

    /**
     * Assets that were ever in the depot: in a snapshot or in one of its bookings.
     *
     * @return Asset[]
     */
    public function findHeldIn(SubAccount $depot): array
    {
        return $this->createQueryBuilder('s')
            ->andWhere('s.id IN (SELECT IDENTITY(h.asset) FROM App\\Entity\\HoldingSnapshot h WHERE h.subAccount = :depot)
                OR s.id IN (SELECT IDENTITY(st.asset) FROM App\\Entity\\AssetTransaction st WHERE st.depot = :depot)')
            ->setParameter('depot', $depot)
            ->getQuery()
            ->getResult();
    }
}
