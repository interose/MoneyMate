<?php

namespace App\Lib\Transaction;

use App\Entity\CategoryAssignmentRule;
use App\Entity\Transaction;
use Fhp\Model\StatementOfAccount\Transaction as FhpTransaction;

/**
 * Decides whether a rule matches a transaction. Used for importing (bank
 * transactions) as well as for the rule preview (stored transactions).
 *
 * Simple rules: case-insensitive "contains". Regex rules: the pattern without
 * delimiters plus the flags i (case-insensitive), m (multiline), w (whole field).
 */
final class RuleMatcher
{
    /**
     * @return array{0: int, 1: int}|null byte offset and length of the hit, null if the rule doesn't match
     */
    public function match(CategoryAssignmentRule $rule, ?string $value): ?array
    {
        $value = (string) $value;
        $pattern = (string) $rule->getRule();

        if ('' === $pattern || '' === $value) {
            return null;
        }

        if (!$rule->isRegex()) {
            $offset = mb_stripos($value, $pattern);

            return false === $offset ? null : [strlen(mb_substr($value, 0, $offset)), strlen($pattern)];
        }

        $regex = $this->compile($rule);
        if (null === $regex || 1 !== @preg_match($regex, $value, $hit, PREG_OFFSET_CAPTURE)) {
            return null;
        }

        return [$hit[0][1], strlen($hit[0][0])];
    }

    /**
     * The PCRE for a regex rule, or null if the expression is invalid.
     */
    public function compile(CategoryAssignmentRule $rule): ?string
    {
        $body = (string) $rule->getRule();
        $flags = $rule->getFlags();

        // Rules saved before the redesign contain delimiters and flags: /…/i
        if (preg_match('~^/(.+)/([a-z]*)$~s', $body, $legacy)) {
            $body = $legacy[1];
            $flags = $legacy[2];
        }

        if (str_contains($flags, 'w')) {
            $body = '^(?:'.$body.')$';
        }

        $regex = '~'.str_replace('~', '\~', $body).'~u'.(str_contains($flags, 'i') ? 'i' : '').(str_contains($flags, 'm') ? 'm' : '');

        return false === @preg_match($regex, '') ? null : $regex;
    }

    public function valueOfStored(CategoryAssignmentRule $rule, Transaction $transaction): string
    {
        return $this->value($rule, $transaction->getName(), $transaction->getDescriptionRaw() ?? $transaction->getDescription(), $transaction->getAccountNumber());
    }

    public function valueOfImported(CategoryAssignmentRule $rule, FhpTransaction $transaction): string
    {
        return $this->value($rule, $transaction->getName(), $transaction->getDescription1(), $transaction->getAccountNumber());
    }

    private function value(CategoryAssignmentRule $rule, ?string $name, ?string $description, ?string $iban): string
    {
        return match ($rule->getTransactionField()) {
            CategoryAssignmentRule::TRANSACTION_FIELD_DESCRIPTION => (string) $description,
            CategoryAssignmentRule::TRANSACTION_FIELD_NAME_AND_DESCRIPTION => trim($name.' '.$description),
            CategoryAssignmentRule::TRANSACTION_FIELD_IBAN => str_replace(' ', '', (string) $iban),
            default => (string) $name,
        };
    }
}
