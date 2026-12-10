<?php

namespace App\Repository;

use App\Entity\SecurityTransaction;
use App\Entity\SubAccount;
use App\Entity\Transaction;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<Transaction>
 */
class TransactionRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Transaction::class);
    }

    public function findBySearch(int $month, int $year, ?string $sort = null, string $direction = 'DESC', ?string $query = null): array
    {
        $qb = $this->createQueryBuilder('t');
        $qb->addSelect('c');
        $qb->leftJoin('t.category', 'c');

        if (null !== $query && strlen($query) > 0) {
            $qb->orWhere($qb->expr()->like('t.name', ':name'))->setParameter('name', '%'.$query.'%');
            $qb->orWhere($qb->expr()->like('t.descriptionRaw', ':name'))->setParameter('name', '%'.$query.'%');
        } else {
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

    /**
     * Transactions booked since the given date, newest first, with category and splits loaded.
     *
     * @return Transaction[]
     */
    public function findSinceWithCategory(\DateTimeInterface $since): array
    {
        return $this->createQueryBuilder('t')
            ->addSelect('c', 's')
            ->leftJoin('t.category', 'c')
            ->leftJoin('t.splitTransactions', 's')
            ->where('t.valutaDate >= :since')
            ->setParameter('since', $since)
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
    public function getMonthlyTotals(\DateTimeInterface $from, \DateTimeInterface $to): array
    {
        $sql = <<<SQL
SELECT DATE_FORMAT(t.valuta_date, '%Y-%m') AS month,
    SUM(CASE WHEN t.credit_debit = 'credit' THEN t.amount ELSE 0 END) AS income,
    SUM(CASE WHEN t.credit_debit = 'credit' THEN 0 ELSE t.amount END) AS spending
FROM transaction t
WHERE t.valuta_date >= :from AND t.valuta_date < :to
GROUP BY month
SQL;
        $totals = [];
        foreach ($this->getEntityManager()->getConnection()->executeQuery($sql, ['from' => $from->format('Y-m-d'), 'to' => $to->format('Y-m-d')])->fetchAllAssociative() as $row) {
            $totals[$row['month']] = ['income' => (int) $row['income'], 'spending' => (int) $row['spending']];
        }

        return $totals;
    }

    /**
     * @return Transaction[] the biggest debits of the period
     */
    public function findLargestExpenses(\DateTimeInterface $from, \DateTimeInterface $to, int $limit = 5): array
    {
        return $this->createQueryBuilder('t')
            ->addSelect('c', 'g')
            ->leftJoin('t.category', 'c')
            ->leftJoin('c.categoryGroup', 'g')
            ->where('t.valutaDate >= :from AND t.valutaDate < :to')
            ->andWhere("t.creditDebit <> 'credit' OR t.creditDebit IS NULL")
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
    public function findFixedCosts(\DateTimeInterface $from, \DateTimeInterface $to): array
    {
        return $this->createQueryBuilder('t')
            ->addSelect('c', 'g')
            ->join('t.category', 'c')
            ->join('c.categoryGroup', 'g')
            ->where('t.valutaDate >= :from AND t.valutaDate < :to')
            ->andWhere('g.fixedCost = true')
            ->andWhere("t.creditDebit <> 'credit' OR t.creditDebit IS NULL")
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
    public function getUncategorized(\DateTimeInterface $from, \DateTimeInterface $to): array
    {
        $sql = <<<SQL
SELECT COUNT(*) AS count, COALESCE(SUM(CASE WHEN t.credit_debit = 'credit' THEN 0 ELSE t.amount END), 0) AS spent
FROM transaction t
WHERE t.category_id IS NULL
  AND NOT EXISTS (SELECT 1 FROM split_transaction s WHERE s.transaction_id = t.id)
  AND t.valuta_date >= :from AND t.valuta_date < :to
SQL;
        $row = $this->getEntityManager()->getConnection()->executeQuery($sql, ['from' => $from->format('Y-m-d'), 'to' => $to->format('Y-m-d')])->fetchAssociative();

        return ['count' => (int) $row['count'], 'spent' => (int) $row['spent']];
    }

    /**
     * Bookings of the given accounts that mention one of the terms (ISIN, WKN) and are not
     * yet linked to a security transaction. The caller checks word boundaries.
     *
     * @param SubAccount[] $accounts
     * @param string[]     $terms
     *
     * @return Transaction[] oldest first
     */
    public function findSecurityBookingCandidates(array $accounts, array $terms): array
    {
        if ([] === $accounts || [] === $terms) {
            return [];
        }

        $qb = $this->createQueryBuilder('t')
            ->leftJoin(SecurityTransaction::class, 'st', 'ON', 'st.transaction = t')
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
