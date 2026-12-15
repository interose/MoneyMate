<?php

namespace App\Lib\Depot;

use App\Config\AssetTransactionType;
use App\Config\AssetType;
use App\Config\SubAccountUsage;
use App\Entity\Asset;
use App\Entity\AssetTransaction;
use App\Entity\SubAccount;
use App\Entity\Transaction;
use App\Lib\Manager\SettingsManager;
use App\Repository\AssetRepository;
use App\Repository\SubAccountRepository;
use App\Repository\TransactionRepository;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Finds the buys, sells and dividends of a depot's positions in the bookings of its clearing
 * account (the main account if none is set) by ISIN or WKN in the booking text. Bookings that
 * look like depot business and name an unknown ISIN create that asset, so positions
 * sold before the first depot fetch are found as well. A booking is linked at most once;
 * wrong ones are marked ignored on the bookings page, never removed by the recognition.
 *
 * Direction and wording decide the type: money out is a buy (Kauf, Wertpapier, Sparplan …),
 * money in a dividend (Dividende, Ertrag, Ausschüttung …) or a sale (Verkauf, Wertpapiergutschrift …).
 * Anything else that mentions an asset is left out, e.g. tax bookings or the direct debit
 * that moves money onto the clearing account for a savings plan.
 */
final class BookingMatcher
{
    private const DIVIDEND_WORDS = '/dividend|ertrag|aussch(ü|ue)ttung|zinsgutschrift|kupon|coupon|distribution/i';
    private const SELL_WORDS = '/verkauf|wertpapiergutschrift|r(ü|ue)ckzahlung|tilgung|einl(ö|oe)sung|sale/i';
    private const BUY_WORDS = '/kauf|wertpapier|sparplan|abrechnung|zeichnung|order|purchase/i';
    /** Pre-filter for bookings that may name an unknown asset (the ISIN check digit decides) */
    private const ASSET_WORDS = ['wertpapier', 'kauf', 'ertrag', 'dividend', 'aussch', 'sparplan', 'stk', 'isin'];
    /** Booking words stripped when guessing an asset name from the text before its ISIN */
    private const NAME_NOISE = '/\b(wertpapier\w*|wp-?\w*|kauf|verkauf|ertrag\w*|dividende\w*|zins\w*|aussch(ü|ue)ttung\w*|sparplan\w*|gutschrift|abrechnung|order\w*|depot\w*|isin|wkn|stk\.?|st(ü|ue)ck)\b/iu';
    private const SKIP_WORDS = '/vorabpauschale|steuerbuchung|steuerkorrektur|steuererstattung|kapitalertragsteuer\s*nachbelastung|depotgeb(ü|ue)hr/i';
    /** "STK 9" is the usual form, "9 STK" the fallback */
    private const QUANTITY = [
        '/\b(?:STK|ST(?:Ü|UE)CK|ANTEILE|SHARES)\.?:?\s*([0-9][0-9.,]*)/iu',
        '/(?<![0-9.,])([0-9][0-9.,]*)\s*(?:STK|ST(?:Ü|UE)CK|ANTEILE)\b/iu',
    ];

    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly SubAccountRepository $subAccountRepository,
        private readonly AssetRepository $assetRepository,
        private readonly TransactionRepository $transactionRepository,
        private readonly SettingsManager $settingsManager,
        private readonly AssetResolver $assetResolver,
    ) {
    }

    /**
     * Runs for every enabled depot, e.g. after new statements were imported.
     *
     * @return int bookings recognized
     */
    public function matchAll(): int
    {
        $found = 0;
        foreach ($this->subAccountRepository->findBy(['usage' => SubAccountUsage::DEPOT, 'enabled' => true]) as $depot) {
            $found += $this->match($depot);
        }

        return $found;
    }

    /**
     * @return int bookings recognized
     */
    public function match(SubAccount $depot): int
    {
        $assets = $this->assetRepository->findHeldIn($depot);
        $accounts = $this->clearingAccounts($depot);
        $terms = [];
        foreach ($assets as $asset) {
            $terms[] = $asset->getIsin();
            if ($asset->getWkn()) {
                $terms[] = $asset->getWkn();
            }
        }

        $this->repairNames($assets);

        $found = 0;
        foreach ($this->transactionRepository->findAssetBookingCandidates($accounts, array_merge($terms, self::ASSET_WORDS)) as $booking) {
            $text = self::text($booking);
            $asset = $this->findMentioned($assets, $text);
            $isins = $asset ? [] : AssetResolver::findIsins($text);
            $type = $asset || $isins ? self::type($booking, $text) : null;
            if (null === $type) {
                continue;
            }
            if (null === $asset) {
                $asset = $this->assetResolver->resolve($isins[0], self::nameBefore($booking, $isins[0]));
                $assets[] = $asset;
            }

            $this->entityManager->persist((new AssetTransaction())
                ->setDepot($depot)
                ->setAsset($asset)
                ->setTransaction($booking)
                ->setType($type)
                ->setDate(\DateTimeImmutable::createFromInterface($booking->getBookingDate())->setTime(0, 0))
                ->setQuantity(AssetTransactionType::DIVIDEND === $type ? null : self::quantity($text))
                ->setAmount(abs((int) $booking->getAmount())));
            ++$found;
        }
        $this->entityManager->flush();

        return $found;
    }

    /**
     * Assets created from a booking keep the ISIN (or, before this check existed, a piece of
     * booking text like "SVWZ+Zins") as name until a depot listing names them: guess again from
     * one of their bookings.
     *
     * @param Asset[] $assets
     */
    private function repairNames(array $assets): void
    {
        foreach ($assets as $asset) {
            $name = (string) $asset->getName();
            if ($name !== $asset->getIsin() && !preg_match('/^[A-Z]{4}\+/', $name)) {
                continue;
            }
            $linked = $this->entityManager->getRepository(AssetTransaction::class)->createQueryBuilder('st')
                ->andWhere('st.asset = :asset')->andWhere('st.transaction IS NOT NULL')
                ->setParameter('asset', $asset)->setMaxResults(1)
                ->getQuery()->getOneOrNullResult();
            $guess = $linked ? self::nameBefore($linked->getTransaction(), $asset->getIsin()) : null;
            if ($guess) {
                $asset->setName($guess)->setType(AssetType::guess($guess));
            }
        }
    }

    /**
     * The depot's clearing account, the main account if it has none.
     *
     * @return SubAccount[]
     */
    private function clearingAccounts(SubAccount $depot): array
    {
        $account = $depot->getClearingAccount() ?? $this->settingsManager->getMainAccount();

        return $account ? [$account] : [];
    }

    /**
     * The ISIN wins; a WKN must stand as a word of its own (it is only six characters).
     *
     * @param Asset[] $assets
     */
    private function findMentioned(array $assets, string $text): ?Asset
    {
        // banks glue the ISIN to the words around it ("Kauf ISINIE00BYZK4552ISHS …"); 12 characters are unique enough
        foreach ($assets as $asset) {
            if (str_contains(strtoupper($text), $asset->getIsin())) {
                return $asset;
            }
        }
        foreach ($assets as $asset) {
            if ($asset->getWkn() && self::mentions($text, $asset->getWkn())) {
                return $asset;
            }
        }

        return null;
    }

    private static function mentions(string $text, string $term): bool
    {
        return 1 === preg_match('/(?<![A-Z0-9])'.preg_quote($term, '/').'(?![A-Z0-9])/i', $text);
    }

    private static function type(Transaction $booking, string $text): ?AssetTransactionType
    {
        if (preg_match(self::SKIP_WORDS, $text)) {
            return null;
        }
        if ('credit' !== $booking->getCreditDebit()) {
            return preg_match(self::BUY_WORDS, $text) ? AssetTransactionType::BUY : null;
        }

        return match (true) {
            1 === preg_match(self::DIVIDEND_WORDS, $text) => AssetTransactionType::DIVIDEND,
            1 === preg_match(self::SELL_WORDS, $text) => AssetTransactionType::SELL,
            default => null,
        };
    }

    /**
     * "STK 12,5", "Stück 1.000", "9 STK" → decimal string; null when the text names none.
     */
    public static function quantity(string $text): ?string
    {
        $m = [];
        foreach (self::QUANTITY as $pattern) {
            if (preg_match($pattern, $text, $m)) {
                break;
            }
        }
        if (!$m) {
            return null;
        }
        $number = rtrim($m[1], '.,');

        if (str_contains($number, ',')) {
            $number = str_replace(['.', ','], ['', '.'], $number);
        } elseif (preg_match('/^\d{1,3}(\.\d{3})+$/', $number)) {
            $number = str_replace('.', '', $number);
        }

        return is_numeric($number) && (float) $number > 0 ? number_format((float) $number, 6, '.', '') : null;
    }

    /**
     * The asset name around its ISIN in the booking text: the words before it
     * ("WERTPAPIERKAUF MICROSOFT CORP. US5949181045 STK 9" → "MICROSOFT CORP."), or after it when
     * nothing usable is in front ("WP.ABRECHNUNG 0430698640001Kauf ISINIE00BYZK4552ISHS IV.AUTO.+ROBOTIC.ETF"
     * → "ISHS IV.AUTO.+ROBOTIC.ETF"). Null when neither side has a name.
     */
    public static function nameBefore(Transaction $booking, string $isin): ?string
    {
        foreach ([$booking->getDescriptionRaw(), $booking->getDescription(), $booking->getName(), $booking->getBookingText()] as $field) {
            $pos = $field ? stripos($field, $isin) : false;
            if (false === $pos) {
                continue;
            }
            $before = self::cleanName(substr($field, 0, $pos), fromEnd: true);
            if (null !== $before) {
                return $before;
            }
            $after = preg_split('/\b(STK|ST(Ü|UE)CK|KURS|ISIN|WKN)\b|[A-Z]{4}\+/iu', substr($field, $pos + strlen($isin)))[0];

            return self::cleanName($after, fromEnd: false);
        }

        return null;
    }

    private static function cleanName(string $text, bool $fromEnd): ?string
    {
        $text = preg_replace('/\b[A-Z]{4}\+/', ' ', $text);          // SEPA tags like SVWZ+, EREF+
        $text = preg_replace('/\S*\d{4,}\S*/', ' ', $text);          // reference numbers
        $text = preg_replace(self::NAME_NOISE, ' ', $text);
        $text = trim(preg_replace('/\s+/', ' ', $text), " \t-:/,;");
        if (mb_strlen($text) > 60) {
            $text = trim($fromEnd ? mb_substr($text, -60) : mb_substr($text, 0, 60));
        }

        return preg_match('/\p{L}{3}/u', $text) ? $text : null;
    }

    private static function text(Transaction $booking): string
    {
        return implode(' ', array_filter([$booking->getName(), $booking->getBookingText(), $booking->getDescriptionRaw(), $booking->getDescription()]));
    }
}
