<?php

namespace App\Tests\Controller;

use App\Entity\CategoryAssignmentRule;
use App\Tests\Support\AppWebTestCase;

class RuleControllerTest extends AppWebTestCase
{
    public function testCreateRuleAndAssignUncategorizedMatches(): void
    {
        $sub = $this->data->subAccount($this->data->account());
        $this->data->setMain($sub);
        $category = $this->data->category('Streaming test');
        $open = $this->data->transaction($sub, 'NETFLIX.COM', 1399);

        $crawler = $this->client->request('GET', '/settings/rules/new');
        $form = $crawler->selectButton('Create rule')->form([
            'category_assignment_rule[name]' => 'Streaming',
            'category_assignment_rule[rule]' => 'netflix',
            'category_assignment_rule[category]' => $category->getId(),
            'category_assignment_rule[applyToUncategorized]' => '1',
        ]);
        $form['category_assignment_rule[type]']->select('0');
        $this->client->submit($form);

        self::assertResponseRedirects('/settings/rules/');
        $this->client->followRedirect();
        self::assertFlash('Rule created.');
        self::assertSelectorTextContains('#rule-list', 'Streaming');

        $rule = $this->em->getRepository(CategoryAssignmentRule::class)->findOneBy(['name' => 'Streaming']);
        self::assertSame(3, $rule->getPriority());
        self::assertTrue($rule->isActive());
        self::assertSame($category->getId(), $this->em->find($open::class, $open->getId())->getCategory()?->getId());
    }

    public function testValidationAndInvalidRegex(): void
    {
        $crawler = $this->client->request('GET', '/settings/rules/new');
        $form = $crawler->selectButton('Create rule')->form([
            'category_assignment_rule[name]' => '',
            'category_assignment_rule[rule]' => '(broken',
        ]);
        $form['category_assignment_rule[type]']->select('1');
        $this->client->submit($form);

        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('form', 'Give the rule a name.');
        self::assertSelectorTextContains('form', 'This is not a valid regular expression.');
        self::assertSelectorTextContains('form', 'Choose a category.');
    }

    public function testPreviewHighlightsMatchesWithoutSaving(): void
    {
        $sub = $this->data->subAccount($this->data->account());
        $this->data->setMain($sub);
        $this->data->transaction($sub, 'Preview Bakery GmbH', 450);
        $before = $this->em->getRepository(CategoryAssignmentRule::class)->count([]);

        $this->client->request('POST', '/settings/rules/preview', ['category_assignment_rule' => [
            'type' => '0', 'rule' => 'bakery', 'transactionField' => '0',
        ]]);

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('mark', 'Bakery');
        self::assertSelectorTextContains('body', 'uncategorized');
        self::assertSame($before, $this->em->getRepository(CategoryAssignmentRule::class)->count([]));
    }

    public function testFilterAndDelete(): void
    {
        $category = $this->data->category('Filter test');
        $this->data->rule('Simple one', 'abc', $category);
        $regex = $this->data->rule('Regex one', '^abc', $category, CategoryAssignmentRule::TYPE_REGEX);

        $this->client->request('GET', '/settings/rules/?filter=regex');
        self::assertSelectorTextContains('#rule-list', 'Regex one');
        self::assertSelectorTextNotContains('#rule-list', 'Simple one');

        $crawler = $this->client->request('GET', '/settings/rules/'.$regex->getId().'/edit');
        $this->client->submit($crawler->selectButton('Delete rule')->form());

        self::assertResponseRedirects('/settings/rules/');
        self::assertNull($this->em->getRepository(CategoryAssignmentRule::class)->findOneBy(['name' => 'Regex one']));
    }
}
