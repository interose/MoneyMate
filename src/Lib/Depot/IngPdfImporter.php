<?php

namespace App\Lib\Depot;

use App\Config\AssetTransactionType;
use App\Entity\AssetTransaction;
use App\Entity\SubAccount;
use Doctrine\ORM\EntityManagerInterface;
use Smalot\PdfParser\Parser;

/**
 * One-off import of ING Direkt-Depot PDFs (Wertpapierabrechnung Kauf/Verkauf, Dividenden- und
 * Ertragsgutschrift) from before the year FinTS still delivers. Bookings come in as manual ones
 * (no Transaction). The patterns match exactly the ING layout of 2021–2026, nothing else.
 *
 * Date is the Valuta, amount the "Endbetrag"/"Gesamtbetrag" (fees and taxes included), like a
 * booking recognized on the clearing account. A PDF is left out when a booking of the same
 * asset, type and amount exists within a few days (e.g. already recognized from FinTS).
 * "Storno der Ordernummer X" drops order X and is not imported itself; Vorabpauschale is skipped.
 */
final class IngPdfImporter
{
    private const DUPLICATE_DAYS = 7;

    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly AssetResolver $assetResolver,
    ) {
    }

    /**
     * @param string[] $files
     *
     * @return list<array{file: string, status: string, booking: ?array}> one row per file
     */
    public function import(SubAccount $depot, array $files, bool $dryRun): array
    {
        $parser = new Parser();
        $parsed = [];
        $cancelled = [];
        foreach ($files as $file) {
            try {
                $text = self::normalize($parser->parseFile($file)->getText());
            } catch (\Throwable $e) {
                $parsed[] = ['file' => $file, 'status' => 'error: '.$e->getMessage(), 'booking' => null];
                continue;
            }
            if (preg_match('/^Storno der Ordernummer\s+(\S+)/m', $text, $m)) {
                $cancelled[$m[1]] = true;
                $parsed[] = ['file' => $file, 'status' => 'storno', 'booking' => null];
                continue;
            }
            $booking = self::parse($text);
            $parsed[] = ['file' => $file, 'status' => \is_array($booking) ? 'new' : $booking, 'booking' => \is_array($booking) ? $booking : null];
        }

        $seen = [];
        foreach ($parsed as &$row) {
            $b = $row['booking'];
            if (null === $b) {
                continue;
            }
            if (null !== $b['order'] && isset($cancelled[$b['order']])) {
                $row['status'] = 'cancelled';
                continue;
            }
            $key = $b['order'] ?? implode('|', [$b['isin'], $b['type']->value, $b['date']->format('Y-m-d'), $b['amount']]);
            if (isset($seen[$key])) {
                $row['status'] = 'duplicate (pdf)';
                continue;
            }
            $seen[$key] = true;

            $asset = $this->assetResolver->resolve($b['isin'], $b['name']);
            if (null === $asset->getWkn() && $b['wkn']) {
                $asset->setWkn($b['wkn']);
            }
            if (null !== $asset->getId() && $this->exists($depot, $asset->getId(), $b)) {
                $row['status'] = 'duplicate (db)';
                continue;
            }
            if (!$dryRun) {
                $this->entityManager->persist((new AssetTransaction())
                    ->setDepot($depot)
                    ->setAsset($asset)
                    ->setType($b['type'])
                    ->setDate($b['date'])
                    ->setQuantity($b['quantity'])
                    ->setAmount($b['amount']));
            }
        }
        unset($row);

        if ($dryRun) {
            $this->entityManager->clear();
        } else {
            $this->entityManager->flush();
        }

        return $parsed;
    }

    /**
     * @return array{type: AssetTransactionType, order: ?string, isin: string, wkn: ?string, name: ?string, date: \DateTimeImmutable, quantity: ?string, amount: int}|string the booking or why it was skipped
     */
    public static function parse(string $text): array|string
    {
        $text = self::normalize($text);
        if (preg_match('/^Vorabpauschale\s*$/m', $text)) {
            return 'skipped: Vorabpauschale';
        }
        $type = match (true) {
            1 === preg_match('/^Wertpapierabrechnung\s+Kauf/m', $text) => AssetTransactionType::BUY,
            1 === preg_match('/^Wertpapierabrechnung\s+Verkauf/m', $text) => AssetTransactionType::SELL,
            1 === preg_match('/^(Dividendengutschrift|Ertragsgutschrift)\s*$/m', $text) => AssetTransactionType::DIVIDEND,
            default => null,
        };
        if (null === $type) {
            return 'skipped: unknown document';
        }
        if (!preg_match('/^ISIN \(WKN\)\s+([A-Z]{2}[A-Z0-9]{9}[0-9])\s*\(([A-Z0-9]{6})\)/m', $text, $isin)) {
            return 'error: no ISIN';
        }
        if (!preg_match('/^(?:Endbetrag|Gesamtbetrag) zu Ihren (?:Lasten|Gunsten)\s*EUR\s+([0-9.]+,[0-9]{2})/m', $text, $amount)) {
            return 'error: no amount';
        }
        if (!preg_match('/^(?:Valuta|Zahltag)\s+(\d{2}\.\d{2}\.\d{4})/m', $text, $date)) {
            return 'error: no date';
        }
        preg_match('/^Ordernummer\s+(\d+\.\d+)/m', $text, $order);
        preg_match('/^Wertpapierbezeichnung\s+(.+)$/m', $text, $name);
        preg_match('/^Nominale\s+(?:Stück\s+([0-9.,]+)|([0-9.,]+)\s+Stück)/m', $text, $quantity); // no /u: the text holds invalid UTF-8 bytes
        $quantity = ($quantity[1] ?? '') ?: ($quantity[2] ?? '');

        return [
            'type' => $type,
            'order' => $order[1] ?? null,
            'isin' => $isin[1],
            'wkn' => $isin[2],
            'name' => isset($name[1]) ? trim(mb_scrub($name[1], 'UTF-8')) : null,
            'date' => \DateTimeImmutable::createFromFormat('!d.m.Y', $date[1]),
            // like the recognition: no quantity on dividends
            'quantity' => AssetTransactionType::DIVIDEND !== $type && '' !== $quantity ? number_format((float) self::decimal($quantity), 6, '.', '') : null,
            'amount' => (int) round((float) self::decimal($amount[1]) * 100),
        ];
    }

    /** The older layout separates words with non-breaking spaces. */
    private static function normalize(string $text): string
    {
        return str_replace("\u{00A0}", ' ', $text);
    }

    private function exists(SubAccount $depot, int $assetId, array $b): bool
    {
        return null !== $this->entityManager->getRepository(AssetTransaction::class)->createQueryBuilder('st')
            ->select('st.id')
            ->andWhere('st.depot = :depot')->andWhere('st.asset = :asset')
            ->andWhere('st.type = :type')->andWhere('st.amount = :amount')
            ->andWhere('st.date BETWEEN :from AND :to')
            ->setParameter('depot', $depot)->setParameter('asset', $assetId)
            ->setParameter('type', $b['type'])->setParameter('amount', $b['amount'])
            ->setParameter('from', $b['date']->modify('-'.self::DUPLICATE_DAYS.' days')->format('Y-m-d'))
            ->setParameter('to', $b['date']->modify('+'.self::DUPLICATE_DAYS.' days')->format('Y-m-d'))
            ->setMaxResults(1)->getQuery()->getOneOrNullResult();
    }

    /** "1.234,56" → "1234.56" */
    private static function decimal(string $number): string
    {
        return str_replace(['.', ','], ['', '.'], $number);
    }
}
