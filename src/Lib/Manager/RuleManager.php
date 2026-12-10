<?php

namespace App\Lib\Manager;

use App\Entity\CategoryAssignmentRule;
use App\Entity\Transaction;
use App\Lib\Transaction\RuleMatcher;
use App\Repository\TransactionRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Contracts\Service\ResetInterface;

/**
 * Tests rules against the stored transactions: live preview, match counts
 * and assigning a rule's category to uncategorized matches.
 */
final class RuleManager implements ResetInterface
{
    public const TEST_MONTHS = 12;

    /** @var Transaction[]|null */
    private ?array $transactions = null;

    public function __construct(
        private readonly TransactionRepository $transactionRepository,
        private readonly RuleMatcher $matcher,
        private readonly EntityManagerInterface $entityManager,
        private readonly SettingsManager $settingsManager,
    ) {
    }

    public function reset(): void
    {
        $this->transactions = null;
    }

    /**
     * @return array{tested: int, matches: list<array{transaction: Transaction, pre: string, hit: string, post: string}>, uncategorized: int}
     */
    public function preview(CategoryAssignmentRule $rule): array
    {
        $matches = [];
        $uncategorized = 0;

        foreach ($this->findMatches($rule) as [$transaction, $value, $hit]) {
            $matches[] = [
                'transaction' => $transaction,
                'pre' => substr($value, 0, $hit[0]),
                'hit' => substr($value, $hit[0], $hit[1]),
                'post' => substr($value, $hit[0] + $hit[1]),
            ];
            if ($this->isUncategorized($transaction)) {
                ++$uncategorized;
            }
        }

        return ['tested' => count($this->getTransactions()), 'matches' => $matches, 'uncategorized' => $uncategorized];
    }

    /**
     * @param CategoryAssignmentRule[] $rules
     *
     * @return array<int,int> number of matching transactions per rule id
     */
    public function countMatches(array $rules): array
    {
        $counts = [];
        foreach ($rules as $rule) {
            $counts[$rule->getId()] = count($this->findMatches($rule));
        }

        return $counts;
    }

    /**
     * Assigns the rule's category to matching transactions that have none yet.
     */
    public function applyToUncategorized(CategoryAssignmentRule $rule): int
    {
        $applied = 0;
        foreach ($this->findMatches($rule) as [$transaction]) {
            if ($this->isUncategorized($transaction)) {
                $transaction->setCategory($rule->getCategory());
                ++$applied;
            }
        }
        $this->entityManager->flush();

        return $applied;
    }

    /**
     * @return list<array{0: Transaction, 1: string, 2: array{0: int, 1: int}}>
     */
    private function findMatches(CategoryAssignmentRule $rule): array
    {
        if ($rule->isRegex() && null === $this->matcher->compile($rule)) {
            return [];
        }

        $matches = [];
        foreach ($this->getTransactions() as $transaction) {
            $value = $this->matcher->valueOfStored($rule, $transaction);
            $hit = $this->matcher->match($rule, $value);
            if (null !== $hit) {
                $matches[] = [$transaction, $value, $hit];
            }
        }

        return $matches;
    }

    private function isUncategorized(Transaction $transaction): bool
    {
        return null === $transaction->getCategory() && $transaction->getSplitTransactions()->isEmpty();
    }

    /**
     * @return Transaction[]
     */
    private function getTransactions(): array
    {
        $main = $this->settingsManager->getMainAccount();

        return $this->transactions ??= null === $main ? [] : $this->transactionRepository->findSinceWithCategory(
            $main,
            new \DateTimeImmutable(sprintf('-%d months', self::TEST_MONTHS))
        );
    }
}
