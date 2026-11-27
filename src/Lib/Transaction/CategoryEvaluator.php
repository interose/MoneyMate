<?php

namespace App\Lib\Transaction;

use App\Entity\Category;
use App\Entity\CategoryAssignmentRule;
use App\Repository\CategoryAssignmentRuleRepository;
use Fhp\Model\StatementOfAccount\Transaction;
use Symfony\Contracts\Service\ResetInterface;

/**
 * Finds the category for an imported transaction: the first active rule
 * (by priority, then creation order) that matches wins.
 */
class CategoryEvaluator implements ResetInterface
{
    /** @var CategoryAssignmentRule[]|null */
    private ?array $rules = null;

    public function __construct(
        private readonly CategoryAssignmentRuleRepository $repository,
        private readonly RuleMatcher $matcher,
    ) {
    }

    public function reset(): void
    {
        $this->rules = null;
    }

    public function evaluate(Transaction $transaction): ?Category
    {
        $this->rules ??= $this->repository->findActiveOrdered();

        foreach ($this->rules as $rule) {
            if (null !== $this->matcher->match($rule, $this->matcher->valueOfImported($rule, $transaction))) {
                return $rule->getCategory();
            }
        }

        return null;
    }
}
