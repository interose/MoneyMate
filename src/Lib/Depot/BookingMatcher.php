<?php

namespace App\Lib\Depot;

use App\Config\SecurityTransactionType;
use App\Config\SubAccountUsage;
use App\Entity\Security;
use App\Entity\SecurityTransaction;
use App\Entity\SubAccount;
use App\Entity\Transaction;
use App\Lib\Manager\SettingsManager;
use App\Repository\SecurityRepository;
use App\Repository\SubAccountRepository;
use App\Repository\TransactionRepository;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Finds the buys, sells and dividends of a depot's positions in the bookings of its clearing
 * account (the main account if none is set) by ISIN or WKN in the booking text. A booking is
 * linked at most once; recognized bookings are never removed again.
 *
 * Direction decides the type: money out is a buy, money in a dividend when the text says so,
 * otherwise a sale. Tax bookings (Vorabpauschale, Steuer) are left out.
 */
final class BookingMatcher
{
    private const DIVIDEND_WORDS = '/dividend|ertrag|aussch(ü|ue)ttung|zinsgutschrift|kupon|coupon|distribution/i';
    private const SKIP_WORDS = '/vorabpauschale|steuerbuchung|steuerkorrektur|steuererstattung|kapitalertragsteuer\s*nachbelastung|depotgeb(ü|ue)hr/i';
    /** "STK 9" is the usual form, "9 STK" the fallback */
    private const QUANTITY = [
        '/\b(?:STK|ST(?:Ü|UE)CK|ANTEILE|SHARES)\.?:?\s*([0-9][0-9.,]*)/iu',
        '/(?<![0-9.,])([0-9][0-9.,]*)\s*(?:STK|ST(?:Ü|UE)CK|ANTEILE)\b/iu',
    ];

    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly SubAccountRepository $subAccountRepository,
        private readonly SecurityRepository $securityRepository,
        private readonly TransactionRepository $transactionRepository,
        private readonly SettingsManager $settingsManager,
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
        $securities = $this->securityRepository->findHeldIn($depot);
        $accounts = $this->clearingAccounts($depot);
        $terms = [];
        foreach ($securities as $security) {
            $terms[] = $security->getIsin();
            if ($security->getWkn()) {
                $terms[] = $security->getWkn();
            }
        }

        $found = 0;
        foreach ($this->transactionRepository->findSecurityBookingCandidates($accounts, $terms) as $booking) {
            $text = self::text($booking);
            $security = $this->findMentioned($securities, $text);
            $type = $security ? self::type($booking, $text) : null;
            if (null === $type) {
                continue;
            }

            $this->entityManager->persist((new SecurityTransaction())
                ->setDepot($depot)
                ->setSecurity($security)
                ->setTransaction($booking)
                ->setType($type)
                ->setDate(\DateTimeImmutable::createFromInterface($booking->getBookingDate())->setTime(0, 0))
                ->setQuantity(SecurityTransactionType::DIVIDEND === $type ? null : self::quantity($text))
                ->setAmount(abs((int) $booking->getAmount())));
            ++$found;
        }
        $this->entityManager->flush();

        return $found;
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
     * @param Security[] $securities
     */
    private function findMentioned(array $securities, string $text): ?Security
    {
        foreach ($securities as $security) {
            if (self::mentions($text, $security->getIsin())) {
                return $security;
            }
        }
        foreach ($securities as $security) {
            if ($security->getWkn() && self::mentions($text, $security->getWkn())) {
                return $security;
            }
        }

        return null;
    }

    private static function mentions(string $text, string $term): bool
    {
        return 1 === preg_match('/(?<![A-Z0-9])'.preg_quote($term, '/').'(?![A-Z0-9])/i', $text);
    }

    private static function type(Transaction $booking, string $text): ?SecurityTransactionType
    {
        if (preg_match(self::SKIP_WORDS, $text)) {
            return null;
        }
        if ('credit' !== $booking->getCreditDebit()) {
            return SecurityTransactionType::BUY;
        }

        return preg_match(self::DIVIDEND_WORDS, $text) ? SecurityTransactionType::DIVIDEND : SecurityTransactionType::SELL;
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

    private static function text(Transaction $booking): string
    {
        return implode(' ', array_filter([$booking->getName(), $booking->getBookingText(), $booking->getDescriptionRaw(), $booking->getDescription()]));
    }
}
