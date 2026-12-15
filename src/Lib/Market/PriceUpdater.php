<?php

namespace App\Lib\Market;

use App\Entity\Security;
use App\Lib\Depot\SecurityResolver;
use App\Lib\Manager\DepotManager;
use App\Repository\SecurityPriceRepository;
use App\Repository\SecurityRepository;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Log\LoggerInterface;

/**
 * Keeps the daily closes of every security that was ever in a depot, plus the benchmark, up to
 * date: the ticker is looked up once by ISIN, the history is loaded once (from a little before
 * the first booking or snapshot) and afterwards only the missing days are fetched.
 */
final class PriceUpdater
{
    /** iShares Core MSCI World UCITS ETF: stands in for "the market" */
    public const BENCHMARK_ISIN = 'IE00B4L5Y983';
    public const BENCHMARK_NAME = 'iShares Core MSCI World UCITS ETF';
    private const LOOKUP_RETRY_DAYS = 7;
    private const DEFAULT_HISTORY = '-1 year';

    public function __construct(
        private readonly PriceProvider $provider,
        private readonly SecurityRepository $securityRepository,
        private readonly SecurityPriceRepository $priceRepository,
        private readonly SecurityResolver $securityResolver,
        private readonly DepotManager $depotManager,
        private readonly EntityManagerInterface $entityManager,
        private readonly LoggerInterface $logger,
    ) {
    }

    public function benchmark(): Security
    {
        $security = $this->securityResolver->resolve(self::BENCHMARK_ISIN, self::BENCHMARK_NAME);
        $this->entityManager->flush();

        return $security;
    }

    /**
     * Stops asking as soon as the provider refuses requests (rate limit): the rest count as failed.
     *
     * @return array{securities: int, prices: int, failed: list<string>, unknown: list<string>, rateLimited: bool}
     */
    public function updateAll(): array
    {
        $securities = [];
        foreach ($this->depotManager->getDepots() as $depot) {
            foreach ($this->securityRepository->findHeldIn($depot) as $security) {
                $securities[$security->getIsin()] = $security;
            }
        }
        $starts = array_map($this->firstNeeded(...), $securities);
        $benchmark = $this->benchmark();
        $securities[$benchmark->getIsin()] = $benchmark;
        // the benchmark has to reach back to the oldest booking of all
        $starts[$benchmark->getIsin()] = $starts ? min($starts) : $this->firstNeeded($benchmark);

        $stats = ['securities' => 0, 'prices' => 0, 'failed' => [], 'unknown' => [], 'rateLimited' => false];
        foreach ($securities as $isin => $security) {
            if ($stats['rateLimited']) {
                $stats['failed'][] = $security->getName();
                continue;
            }
            try {
                $stored = $this->update($security, $starts[$isin]);
                if (null === $stored) {
                    $stats['unknown'][] = $security->getName();
                    continue;
                }
                ++$stats['securities'];
                $stats['prices'] += $stored;
            } catch (PriceProviderException $e) {
                $this->logger->warning('Price update failed: {message}', ['message' => $e->getMessage()]);
                $stats['failed'][] = $security->getName();
                $stats['rateLimited'] = 429 === $e->getCode();
            }
        }

        return $stats;
    }

    /**
     * @return int|null prices stored, null when the provider knows no symbol for the ISIN
     *
     * @throws PriceProviderException
     */
    public function update(Security $security, \DateTimeImmutable $historyFrom): ?int
    {
        if (null === $security->getTicker()) {
            $checked = $security->getTickerCheckedAt();
            if ($checked && $checked > new \DateTimeImmutable(sprintf('-%d days', self::LOOKUP_RETRY_DAYS))) {
                return null;
            }
            $found = $this->provider->findSymbol($security->getIsin());
            $security->setTicker($found['symbol'] ?? null)->setTickerCheckedAt(new \DateTimeImmutable());
            $this->entityManager->flush();
            if (null === $found) {
                return null;
            }
        }

        $latest = $this->priceRepository->findLatestDate($security);
        $from = $latest ? $latest->modify('+1 day') : $historyFrom;
        if ($from > new \DateTimeImmutable('today')) {
            return 0;
        }

        $history = $this->provider->history($security->getTicker(), $from);
        if ($history['currency'] && $history['currency'] !== $security->getPriceCurrency()) {
            $security->setPriceCurrency($history['currency']);
        }

        return $this->priceRepository->store($security, $history['closes']);
    }

    /**
     * A week before the first booking or snapshot of the security, a year back if it has none.
     */
    private function firstNeeded(Security $security): \DateTimeImmutable
    {
        $first = $this->depotManager->firstActivity($security);

        return ($first ?? new \DateTimeImmutable(self::DEFAULT_HISTORY))->modify('-7 days')->setTime(0, 0);
    }
}
