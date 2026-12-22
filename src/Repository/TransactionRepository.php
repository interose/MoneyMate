<?php

namespace App\Repository;

use App\Entity\AssetTransaction;
use App\Entity\SubAccount;
use App\Entity\Transaction;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\ORM\QueryBuilder;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<Transaction>
 */
class TransactionRepository extends ServiceEntityRepository
{
    /** Shorter search terms are ignored: one or two letters match most transactions. */
    public const int SEARCH_MIN_LENGTH = 3;
    /** A search lists at most this many transactions, the newest ones. */
    public const int SEARCH_LIMIT = 500;

    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Transaction::class);
    }

    /*
     * The household queries below (Transactions, Overview, Categories, rule tests) only look at
     * one account, the main Girokonto. Other Girokonten are clearing accounts of depots.
     */

    public static function isSearch(?string $query): bool
    {
        return mb_strlen(trim($query ?? '')) >= self::SEARCH_MIN_LENGTH;
    }

    /**
     * The transactions of a month, or with a search term (see isSearch()) the newest
     * SEARCH_LIMIT matches of all months, both in the given order.
     *
     * @return Transaction[]
     */
    public function findBySearch(SubAccount $account, int $month, int $year, ?string $sort = null, string $direction = 'DESC', ?string $query = null): array
    {
        $qb = $this->createQueryBuilder('t');
        $qb->addSelect('c');
        $qb->leftJoin('t.category', 'c');

        if (self::isSearch($query)) {
            $ids = $this->searchQueryBuilder($account, $query)
                ->select('t.id')
                ->orderBy('t.valutaDate', 'DESC')
                ->addOrderBy('t.id', 'DESC')
                ->setMaxResults(self::SEARCH_LIMIT)
                ->getQuery()
                ->getSingleColumnResult();
            if ([] === $ids) {
                return [];
            }
            $qb->andWhere('t.id IN (:ids)')->setParameter('ids', $ids);
        } else {
            $qb->andWhere('t.subAccount = :account')->setParameter('account', $account);
            $qb->andWhere('MONTH(t.valutaDate) = :month')->setParameter('month', $month);
            $qb->andWhere('YEAR(t.valutaDate) = :year')->setParameter('year', $year);
        }

        if ($sort) {
            if ('category' === $sort) {
                $qb->orderBy('c.name', $direction);
            } else {
                $qb->orderBy('t.'.$sort, $direction);
            }
        }

        return $qb->getQuery()->getResult();
    }

    /** All matches of a search term, also those beyond SEARCH_LIMIT. */
    public function countBySearch(SubAccount $account, string $query): int
    {
        return (int) $this->searchQueryBuilder($account, $query)
            ->select('COUNT(t.id)')
            ->getQuery()
            ->getSingleScalarResult();
    }

    private function searchQueryBuilder(SubAccount $account, string $query): QueryBuilder
    {
        // % and _ typed by the user are literal; SQLite only knows an escape character from ESCAPE
        $pattern = '%'.strtr(trim($query), ['!' => '!!', '%' => '!%', '_' => '!_']).'%';

        return $this->createQueryBuilder('t')
            ->andWhere('t.subAccount = :account')
            ->andWhere("t.name LIKE :query ESCAPE '!' OR t.descriptionRaw LIKE :query ESCAPE '!'")
            ->setParameter('account', $account)
            ->setParameter('query', $pattern);
    }

    public function findLatestBookingDate(SubAccount $account): ?\DateTimeImmutable
    {
        $date = $this->createQueryBuilder('t')
            ->select('MAX(t.bookingDate)')
            ->andWhere('t.subAccount = :account')
            ->setParameter('account', $account)
            ->getQuery()
            ->getSingleScalarResult();

        return null === $date ? null : new \DateTimeImmutable($date);
    }

    /**
     * Transactions booked since the given date, newest first, with category and splits loaded.
     *
     * @return Transaction[]
     */
    public function findSinceWithCategory(SubAccount $account, \DateTimeInterface $since): array
    {
        return $this->createQueryBuilder('t')
            ->addSelect('c', 's')
            ->leftJoin('t.category', 'c')
            ->leftJoin('t.splitTransactions', 's')
            ->where('t.valutaDate >= :since')
            ->andWhere('t.subAccount = :account')
            ->setParameter('since', $since)
            ->setParameter('account', $account)
            ->orderBy('t.valutaDate', 'DESC')
            ->addOrderBy('t.id', 'DESC')
            ->getQuery()
            ->getResult();
    }

    /**
     * Income (credits) and spending (debits) per month.
     *
     * @return array<string, array{income: int, spending: int}> ['2026-11' => [...]] in cents
     *
     * @throws \Doctrine\DBAL\Exception
     */
    public function getMonthlyTotals(SubAccount $account, \DateTimeInterface $from, \DateTimeInterface $to): array
    {
        $sql = <<<SQL
SELECT strftime('%Y-%m', t.valuta_date) AS month,
    SUM(CASE WHEN t.credit_debit = 'credit' THEN t.amount ELSE 0 END) AS income,
    SUM(CASE WHEN t.credit_debit = 'credit' THEN 0 ELSE t.amount END) AS spending
FROM bank_transaction t
WHERE t.sub_account_id = :account AND t.valuta_date >= :from AND t.valuta_date < :to
GROUP BY month
SQL;
        $totals = [];
        $params = ['account' => $account->getId(), 'from' => $from->format('Y-m-d'), 'to' => $to->format('Y-m-d')];
        foreach ($this->getEntityManager()->getConnection()->executeQuery($sql, $params)->fetchAllAssociative() as $row) {
            $totals[$row['month']] = ['income' => (int) $row['income'], 'spending' => (int) $row['spending']];
        }

        return $totals;
    }

    /**
     * @return Transaction[] the biggest debits of the period
     */
    public function findLargestExpenses(SubAccount $account, \DateTimeInterface $from, \DateTimeInterface $to, int $limit = 5): array
    {
        return $this->createQueryBuilder('t')
            ->addSelect('c', 'g')
            ->leftJoin('t.category', 'c')
            ->leftJoin('c.categoryGroup', 'g')
            ->where('t.valutaDate >= :from AND t.valutaDate < :to')
            ->andWhere("t.creditDebit <> 'credit' OR t.creditDebit IS NULL")
            ->andWhere('t.subAccount = :account')
            ->setParameter('account', $account)
            ->setParameter('from', $from)
            ->setParameter('to', $to)
            ->orderBy('t.amount', 'DESC')
            ->setMaxResults($limit)
            ->getQuery()
            ->getResult();
    }

    /**
     * @return Transaction[] debits in categories whose group counts as fixed costs
     */
    public function findFixedCosts(SubAccount $account, \DateTimeInterface $from, \DateTimeInterface $to): array
    {
        return $this->createQueryBuilder('t')
            ->addSelect('c', 'g')
            ->join('t.category', 'c')
            ->join('c.categoryGroup', 'g')
            ->where('t.valutaDate >= :from AND t.valutaDate < :to')
            ->andWhere('g.fixedCost = true')
            ->andWhere("t.creditDebit <> 'credit' OR t.creditDebit IS NULL")
            ->andWhere('t.subAccount = :account')
            ->setParameter('account', $account)
            ->setParameter('from', $from)
            ->setParameter('to', $to)
            ->orderBy('t.amount', 'DESC')
            ->getQuery()
            ->getResult();
    }

    /**
     * @return array{count: int, spent: int} transactions without category (and without split parts)
     *
     * @throws \Doctrine\DBAL\Exception
     */
    public function getUncategorized(SubAccount $account, \DateTimeInterface $from, \DateTimeInterface $to): array
    {
        $sql = <<<SQL
SELECT COUNT(*) AS count, COALESCE(SUM(CASE WHEN t.credit_debit = 'credit' THEN 0 ELSE t.amount END), 0) AS spent
FROM bank_transaction t
WHERE t.category_id IS NULL
  AND NOT EXISTS (SELECT 1 FROM split_transaction s WHERE s.transaction_id = t.id)
  AND t.sub_account_id = :account
  AND t.valuta_date >= :from AND t.valuta_date < :to
SQL;
        $params = ['account' => $account->getId(), 'from' => $from->format('Y-m-d'), 'to' => $to->format('Y-m-d')];
        $row = $this->getEntityManager()->getConnection()->executeQuery($sql, $params)->fetchAssociative();

        return ['count' => (int) $row['count'], 'spent' => (int) $row['spent']];
    }

    /**
     * Bookings of the given accounts that mention one of the terms (ISIN, WKN) and are not
     * yet linked to an asset transaction. The caller checks word boundaries.
     *
     * @param SubAccount[] $accounts
     * @param string[]     $terms
     *
     * @return Transaction[] oldest first
     */
    public function findAssetBookingCandidates(array $accounts, array $terms): array
    {
        if ([] === $accounts || [] === $terms) {
            return [];
        }

        $qb = $this->createQueryBuilder('t')
            ->leftJoin(AssetTransaction::class, 'st', 'ON', 'st.transaction = t')
            ->andWhere('st.id IS NULL')
            ->andWhere('t.subAccount IN (:accounts)')
            ->setParameter('accounts', $accounts)
            ->orderBy('t.bookingDate', 'ASC')
            ->addOrderBy('t.id', 'ASC');

        $mentions = $qb->expr()->orX();
        foreach (array_values($terms) as $i => $term) {
            foreach (['t.name', 't.description', 't.descriptionRaw', 't.bookingText'] as $field) {
                $mentions->add($qb->expr()->like($field, ':term'.$i));
            }
            $qb->setParameter('term'.$i, '%'.addcslashes($term, '%_').'%');
        }

        return $qb->andWhere($mentions)->getQuery()->getResult();
    }
}
