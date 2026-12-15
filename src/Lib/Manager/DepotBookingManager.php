<?php

namespace App\Lib\Manager;

use App\Entity\AssetTransaction;
use App\Entity\SubAccount;
use App\Lib\Depot\AssetResolver;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Hand-made changes to the bookings of a depot: add, correct, ignore and restore.
 */
final class DepotBookingManager
{
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly AssetResolver $assetResolver,
    ) {
    }

    /**
     * Creates (no depot yet) or updates a booking; an unknown ISIN creates the asset.
     */
    public function save(SubAccount $depot, AssetTransaction $booking, string $isin, ?string $name): void
    {
        $asset = $this->assetResolver->resolve($isin, $name);
        $name = trim((string) $name);
        if ('' !== $name && $name !== $asset->getName()) {
            $asset->setName($name);
        }

        $booking->setDepot($depot)->setAsset($asset);
        if (null !== $booking->getQuantity()) {
            // same scale as the column, like the recognition stores it
            $booking->setQuantity(number_format((float) $booking->getQuantity(), 6, '.', ''));
        }
        $this->entityManager->persist($booking);
        $this->entityManager->flush();
    }

    /**
     * A booking entered by hand is deleted; a recognized one is only ignored, otherwise the
     * recognition would link its bank booking again.
     *
     * @return bool true if deleted, false if ignored
     */
    public function remove(AssetTransaction $booking): bool
    {
        $manual = $booking->isManual();
        $manual ? $this->entityManager->remove($booking) : $booking->setIgnored(true);
        $this->entityManager->flush();

        return $manual;
    }

    public function restore(AssetTransaction $booking): void
    {
        $booking->setIgnored(false);
        $this->entityManager->flush();
    }
}
