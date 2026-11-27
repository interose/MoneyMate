<?php

namespace App\Tests\Lib\Transaction;

use App\Entity\CategoryAssignmentRule;
use App\Entity\Transaction;
use App\Lib\Transaction\RuleMatcher;
use PHPUnit\Framework\TestCase;

class RuleMatcherTest extends TestCase
{
    private RuleMatcher $matcher;

    protected function setUp(): void
    {
        $this->matcher = new RuleMatcher();
    }

    public function testSimpleRuleMatchesCaseInsensitiveAnywhere(): void
    {
        $rule = $this->rule('spotify');

        self::assertSame([4, 7], $this->matcher->match($rule, 'Zur SPOTIFY AB'));
        self::assertNull($this->matcher->match($rule, 'Netflix'));
    }

    public function testSimpleRuleReturnsByteOffsetsForMultibyteText(): void
    {
        $hit = $this->matcher->match($this->rule('bäcker'), 'Café Bäckerei');

        self::assertSame('Bäcker', substr('Café Bäckerei', $hit[0], $hit[1]));
    }

    public function testEmptyPatternOrValueNeverMatches(): void
    {
        self::assertNull($this->matcher->match($this->rule(''), 'anything'));
        self::assertNull($this->matcher->match($this->rule('x'), null));
    }

    public function testRegexRuleUsesFlags(): void
    {
        $rule = $this->rule('(spotify|netflix)', CategoryAssignmentRule::TYPE_REGEX, 'i');
        self::assertNotNull($this->matcher->match($rule, 'NETFLIX.COM'));

        $rule->setFlags('');
        self::assertNull($this->matcher->match($rule, 'NETFLIX.COM'));
    }

    public function testWholeFieldFlagAnchorsTheExpression(): void
    {
        $rule = $this->rule('rewe', CategoryAssignmentRule::TYPE_REGEX, 'iw');

        self::assertNotNull($this->matcher->match($rule, 'REWE'));
        self::assertNull($this->matcher->match($rule, 'REWE Markt'));
    }

    public function testRegexMayContainTheInternalDelimiter(): void
    {
        $rule = $this->rule('a~b', CategoryAssignmentRule::TYPE_REGEX, '');

        self::assertNotNull($this->matcher->compile($rule));
        self::assertNotNull($this->matcher->match($rule, 'xa~bx'));
    }

    public function testLegacyRegexWithDelimitersStillWorks(): void
    {
        $rule = $this->rule('/^amazon/i', CategoryAssignmentRule::TYPE_REGEX, '');

        self::assertNotNull($this->matcher->match($rule, 'Amazon EU'));
        self::assertNull($this->matcher->match($rule, 'Pay Amazon'));
    }

    public function testInvalidRegexIsDetectedAndNeverMatches(): void
    {
        $rule = $this->rule('(broken', CategoryAssignmentRule::TYPE_REGEX);

        self::assertNull($this->matcher->compile($rule));
        self::assertNull($this->matcher->match($rule, '(broken'));
    }

    /**
     * @dataProvider fieldProvider
     */
    public function testValueOfStoredTransactionDependsOnField(int $field, string $expected): void
    {
        $transaction = (new Transaction())
            ->setName('REWE Markt')
            ->setDescriptionRaw('Kartenzahlung 12.11.')
            ->setAccountNumber('DE12 1203 0000 1052 7741 30');

        $rule = $this->rule('x')->setTransactionField($field);

        self::assertSame($expected, $this->matcher->valueOfStored($rule, $transaction));
    }

    public static function fieldProvider(): iterable
    {
        yield 'payee' => [CategoryAssignmentRule::TRANSACTION_FIELD_NAME, 'REWE Markt'];
        yield 'purpose' => [CategoryAssignmentRule::TRANSACTION_FIELD_DESCRIPTION, 'Kartenzahlung 12.11.'];
        yield 'payee + purpose' => [CategoryAssignmentRule::TRANSACTION_FIELD_NAME_AND_DESCRIPTION, 'REWE Markt Kartenzahlung 12.11.'];
        yield 'iban without spaces' => [CategoryAssignmentRule::TRANSACTION_FIELD_IBAN, 'DE12120300001052774130'];
    }

    private function rule(string $pattern, int $type = CategoryAssignmentRule::TYPE_SIMPLE, string $flags = 'i'): CategoryAssignmentRule
    {
        return (new CategoryAssignmentRule())
            ->setRule($pattern)
            ->setType($type)
            ->setFlags($flags)
            ->setTransactionField(CategoryAssignmentRule::TRANSACTION_FIELD_NAME);
    }
}
