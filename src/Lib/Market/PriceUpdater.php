<?php

namespace App\Lib\Market;

use App\Config\AssetType;
use App\Entity\Asset;
use App\Lib\Depot\AssetResolver;
use App\Lib\Manager\DepotManager;
use App\Repository\AssetPriceRepository;
use App\Repository\AssetRepository;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Log\LoggerInterface;

/**
 * Keeps the daily closes of every asset that was ever in a depot, plus the benchmark, up to
 * date: the ticker is looked up once by ISIN, the history is loaded once (from a little before
 * the first booking or snapshot) and afterwards only the missing days are fetched, plus the last
 * week again: a close stored during trading hours is only that moment's price and gets corrected.
 */
final class PriceUpdater
{
    /** iShares Core MSCI World UCITS ETF: stands in for "the market" */
    public const BENCHMARK_ISIN = 'IE00B4L5Y983';
    /** Xetra listing in EUR: the bookings it is compared with are in EUR too */
    private const BENCHMARK_TICKER = 'EUNL.DE';
    public const BENCHMARK_NAME = 'iShares Core MSCI World UCITS ETF';
    private const LOOKUP_RETRY_DAYS = 7;
    private const DEFAULT_HISTORY = '-1 year';
    /** Days before the last stored close that are loaded again */
    private const OVERLAP_DAYS = 7;
    private const PROFILE_RETRY_DAYS = 30;

    public function __construct(
        private readonly PriceProvider $provider,
        private readonly AssetRepository $assetRepository,
        private readonly AssetPriceRepository $priceRepository,
        private readonly AssetResolver $assetResolver,
        private readonly DepotManager $depotManager,
        private readonly EntityManagerInterface $entityManager,
        private readonly LoggerInterface $logger,
    ) {
    }

    public function benchmark(): Asset
    {
        $asset = $this->assetResolver->resolve(self::BENCHMARK_ISIN, self::BENCHMARK_NAME);
        if (null === $asset->getTicker() || !in_array($asset->getPriceCurrency(), [null, 'EUR'], true)) {
            $asset->setTicker(self::BENCHMARK_TICKER)->setTickerCheckedAt(new \DateTimeImmutable())->setPriceCurrency(null);
            if ($asset->getId()) {
                $this->priceRepository->removeFor($asset);
            }
        }
        $this->entityManager->flush();

        return $asset;
    }

    /**
     * Stops asking as soon as the provider refuses requests (rate limit): the rest count as failed.
     *
     * @return array{assets: int, prices: int, failed: list<string>, unknown: list<string>, rateLimited: bool}
     */
    public function updateAll(): array
    {
        $assets = [];
        foreach ($this->depotManager->getDepots() as $depot) {
            foreach ($this->assetRepository->findHeldIn($depot) as $asset) {
                $assets[$asset->getIsin()] = $asset;
            }
        }
        $starts = array_map($this->firstNeeded(...), $assets);
        $benchmark = $this->benchmark();
        $assets[$benchmark->getIsin()] = $benchmark;
        // the benchmark has to reach back to the oldest booking of all
        $starts[$benchmark->getIsin()] = $starts ? min($starts) : $this->firstNeeded($benchmark);

        $stats = ['assets' => 0, 'prices' => 0, 'failed' => [], 'unknown' => [], 'rateLimited' => false];
        foreach ($assets as $isin => $asset) {
            if ($stats['rateLimited']) {
                $stats['failed'][] = $asset->getName();
                continue;
            }
            try {
                $stored = $this->update($asset, $starts[$isin]);
                if (null === $stored) {
                    $stats['unknown'][] = $asset->getName();
                    continue;
                }
                ++$stats['assets'];
                $stats['prices'] += $stored;
            } catch (PriceProviderException $e) {
                $this->logger->warning('Price update failed: {message}', ['message' => $e->getMessage()]);
                $stats['failed'][] = $asset->getName();
                $stats['rateLimited'] = 429 === $e->getCode();
            }
        }
        if (!$stats['rateLimited']) {
            $this->updateProfiles($this->depotManager->getHeldAssets());
        }

        return $stats;
    }

    /**
     * Country and sector of the stocks held now, asked once per stock (again after a month while
     * something is missing). Values that are already there stay, they may be entered by hand.
     * Nice to have only: when the provider refuses, the rest waits for the next run.
     *
     * @param Asset[] $assets
     */
    private function updateProfiles(array $assets): void
    {
        $retry = new \DateTimeImmutable(sprintf('-%d days', self::PROFILE_RETRY_DAYS));
        foreach ($assets as $asset) {
            if (AssetType::STOCK !== $asset->getType() || null === $asset->getTicker()
                || ($asset->getCountry() && $asset->getSector())
                || ($asset->getProfileCheckedAt() && $asset->getProfileCheckedAt() > $retry)) {
                continue;
            }
            try {
                $profile = $this->provider->profile($asset->getTicker());
            } catch (PriceProviderException $e) {
                $this->logger->warning('Company profiles skipped: {message}', ['message' => $e->getMessage()]);

                return;
            }
            $asset->setCountry($asset->getCountry() ?? $profile['country'] ?? null)
                ->setSector($asset->getSector() ?? $profile['sector'] ?? null)
                ->setProfileCheckedAt(new \DateTimeImmutable());
            $this->entityManager->flush();
        }
    }

    /**
     * @return int|null new days stored (corrected ones don't count), null when the provider knows no symbol for the ISIN
     *
     * @throws PriceProviderException
     */
    public function update(Asset $asset, \DateTimeImmutable $historyFrom): ?int
    {
        if (null === $asset->getTicker()) {
            $checked = $asset->getTickerCheckedAt();
            if ($checked && $checked > new \DateTimeImmutable(sprintf('-%d days', self::LOOKUP_RETRY_DAYS))) {
                return null;
            }
            $found = $this->provider->findSymbol($asset->getIsin());
            $asset->setTicker($found['symbol'] ?? null)->setTickerCheckedAt(new \DateTimeImmutable());
            $this->entityManager->flush();
            if (null === $found) {
                return null;
            }
        }

        $latest = $this->priceRepository->findLatestDate($asset);
        $from = $latest ? $latest->modify(sprintf('-%d days', self::OVERLAP_DAYS)) : $historyFrom;

        $history = $this->provider->history($asset->getTicker(), $from);
        if ($history['currency'] && $history['currency'] !== $asset->getPriceCurrency()) {
            $asset->setPriceCurrency($history['currency']);
            $this->entityManager->flush();
        }

        $this->priceRepository->store($asset, $history['closes']);
        $known = $latest?->format('Y-m-d') ?? '';

        return count(array_filter(array_keys($history['closes']), static fn (string $day): bool => $day > $known));
    }

    /**
     * A week before the first booking or snapshot of the asset, a year back if it has none.
     */
    private function firstNeeded(Asset $asset): \DateTimeImmutable
    {
        $first = $this->depotManager->firstActivity($asset);

        return ($first ?? new \DateTimeImmutable(self::DEFAULT_HISTORY))->modify('-7 days')->setTime(0, 0);
    }
}
