<?php

namespace App\Repository;

use App\Entity\Category;
use App\Entity\SubAccount;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<Category>
 */
class CategoryRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Category::class);
    }

    /**
     * @throws \Doctrine\DBAL\Exception
     */
    public function getCategoriesForDropdown(): array
    {
        $sql = <<<SQL
SELECT c.id AS id, c.name AS categoryName, cg.name AS categoryGroupName, cg.color AS categoryGroupColor
FROM category c
LEFT JOIN category_group cg on c.category_group_id = cg.id
ORDER BY cg.name IS NULL, cg.name ASC, c.name ASC
SQL;
        $stmt = $this->getEntityManager()->getConnection()->prepare($sql);
        $results = $stmt->executeQuery()->fetchAllAssociative();

        $nested = [];
        foreach ($results as $row) {
            $groupName = $row['categoryGroupName'] ?? 'Uncategorized';

            if (!isset($nested[$groupName])) {
                $nested[$groupName] = [
//                    'groupId' => $row['categoryGroupId'],
                    'groupName' => $groupName,
                    'color' => $row['categoryGroupColor'] ?? null,
                    'categories' => [],
                ];
            }

            $nested[$groupName]['categories'][] = [
                'id' => $row['id'],
                'name' => $row['categoryName'],
            ];
        }

        return array_values($nested);
    }

    /**
     * Spent per category and month on the given (main) account: debits positive, credits negative. Split parts count for their own category.
     *
     * @return array<int, array<string, int>> [categoryId => ['2026-11' => cents]]
     *
     * @throws \Doctrine\DBAL\Exception
     */
    public function getSpentByMonth(SubAccount $account, \DateTimeInterface $from, \DateTimeInterface $to): array
    {
        $sql = <<<SQL
SELECT x.category_id, strftime('%Y-%m', x.valuta_date) AS month, SUM(x.signed) AS spent
FROM (
    SELECT t.category_id, t.valuta_date, CASE WHEN t.credit_debit = 'credit' THEN -t.amount ELSE t.amount END AS signed
    FROM bank_transaction t
    WHERE t.category_id IS NOT NULL
      AND t.sub_account_id = :account
      AND NOT EXISTS (SELECT 1 FROM split_transaction s WHERE s.transaction_id = t.id)
    UNION ALL
    SELECT s.category_id, t.valuta_date, CASE WHEN t.credit_debit = 'credit' THEN -s.amount ELSE s.amount END AS signed
    FROM split_transaction s
    JOIN bank_transaction t ON t.id = s.transaction_id
    WHERE t.sub_account_id = :account
) x
WHERE x.valuta_date >= :from AND x.valuta_date < :to
GROUP BY x.category_id, month
SQL;
        $rows = $this->getEntityManager()->getConnection()->executeQuery($sql, [
            'account' => $account->getId(),
            'from' => $from->format('Y-m-d'),
            'to' => $to->format('Y-m-d'),
        ])->fetchAllAssociative();

        $spent = [];
        foreach ($rows as $row) {
            $spent[(int) $row['category_id']][$row['month']] = (int) $row['spent'];
        }

        return $spent;
    }

    /**
     * How often each category is used.
     *
     * @return array<int, array{transactions: int, rules: int}>
     *
     * @throws \Doctrine\DBAL\Exception
     */
    public function getUsage(): array
    {
        $sql = <<<SQL
SELECT c.id,
    (SELECT COUNT(*) FROM bank_transaction t WHERE t.category_id = c.id)
        + (SELECT COUNT(*) FROM split_transaction s WHERE s.category_id = c.id) AS transactions,
    (SELECT COUNT(*) FROM category_assignment_rule r WHERE r.category_id = c.id) AS rules
FROM category c
SQL;
        $usage = [];
        foreach ($this->getEntityManager()->getConnection()->executeQuery($sql)->fetchAllAssociative() as $row) {
            $usage[(int) $row['id']] = ['transactions' => (int) $row['transactions'], 'rules' => (int) $row['rules']];
        }

        return $usage;
    }

    /**
     * Cents booked in categories marked as savings (split transactions by their parts), $to excluded.
     *
     * @return array{debit: int, credit: int}
     */
    public function getSavingsTotals(SubAccount $account, \DateTimeInterface $from, \DateTimeInterface $to): array
    {
        $sql = <<<SQL
SELECT SUM(CASE WHEN x.credit_debit = 'credit' THEN 0 ELSE x.amount END) AS debit,
    SUM(CASE WHEN x.credit_debit = 'credit' THEN x.amount ELSE 0 END) AS credit
FROM (
    SELECT t.category_id, t.valuta_date, t.credit_debit, t.amount
    FROM bank_transaction t
    WHERE t.sub_account_id = :account
      AND NOT EXISTS (SELECT 1 FROM split_transaction s WHERE s.transaction_id = t.id)
    UNION ALL
    SELECT s.category_id, t.valuta_date, t.credit_debit, s.amount
    FROM split_transaction s
    JOIN bank_transaction t ON t.id = s.transaction_id
    WHERE t.sub_account_id = :account
) x
JOIN category c ON c.id = x.category_id AND c.savings = 1
WHERE x.valuta_date >= :from AND x.valuta_date < :to
SQL;
        $row = $this->getEntityManager()->getConnection()->executeQuery($sql, [
            'account' => $account->getId(),
            'from' => $from->format('Y-m-d'),
            'to' => $to->format('Y-m-d'),
        ])->fetchAssociative();

        return ['debit' => (int) $row['debit'], 'credit' => (int) $row['credit']];
    }
}
