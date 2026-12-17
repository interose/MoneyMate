<?php

namespace App\Tests\Controller;

use App\Entity\Category;
use App\Entity\CategoryGroup;
use App\Tests\Support\AppWebTestCase;

class CategoryControllerTest extends AppWebTestCase
{
    public function testGroupSettingsAndBudgetAreSaved(): void
    {
        $group = $this->data->group('Budget test');

        $crawler = $this->client->request('GET', '/settings/categories/?group='.$group->getId());
        $form = $crawler->filter('form[name="category_group"]')->form([
            'category_group[name]' => 'Housing test',
            'category_group[budget]' => '400',
            'category_group[color]' => '#2cb',
        ]);
        $form['category_group[fixedCost]']->tick();
        $this->client->submit($form);

        self::assertResponseRedirects('/settings/categories/?group='.$group->getId());
        $saved = $this->em->find(CategoryGroup::class, $group->getId());
        $saved = $this->reload($saved);
        self::assertSame('Housing test', $saved->getName());
        self::assertSame(40000, $saved->getBudget());
        self::assertSame('#2cb', $saved->getColor());
        self::assertTrue($saved->isFixedCost());
    }

    public function testSpendingOfTheMonthAgainstTheBudget(): void
    {
        $sub = $this->data->subAccount($this->data->account());
        $this->data->setMain($sub);
        $group = $this->data->group('Spent test', 10000);
        $category = $this->data->category('Spent category', $group);
        $this->data->transaction($sub, 'Shop', 12345, $category);

        $this->client->request('GET', '/settings/categories/?group='.$group->getId());

        self::assertSelectorTextContains('aside nav a[aria-current="page"]', '123,45 / 100');
        self::assertSelectorTextContains('main section', '+23 % over');
    }

    public function testAddToggleAndDeleteCategory(): void
    {
        $group = $this->data->group('Category crud');

        $crawler = $this->client->request('GET', '/settings/categories/?group='.$group->getId());
        $this->client->submit($crawler->filter('input[name="name"]')->closest('form')->form(['name' => 'Brand new']));
        $this->client->followRedirect();
        self::assertSelectorTextContains('table', 'Brand new');

        $category = $this->em->getRepository(Category::class)->findOneBy(['name' => 'Brand new']);
        $crawler = $this->client->request('GET', '/settings/categories/?group='.$group->getId());
        $this->client->submit($crawler->filter('form[action$="/'.$category->getId().'/toggle/overview"]')->form());
        $category = $this->reload($category);
        self::assertTrue($category->isDashboardIgnore());

        $crawler = $this->client->request('GET', '/settings/categories/?group='.$group->getId());
        $this->client->submit($crawler->filter('form[action$="/'.$category->getId().'/toggle/savings"]')->form());
        $category = $this->reload($category);
        self::assertTrue($category->isSavings());

        $crawler = $this->client->request('GET', '/settings/categories/'.$category->getId().'/edit');
        $this->client->submit($crawler->selectButton('Delete')->form());
        self::assertResponseRedirects('/settings/categories/?group='.$group->getId());
        self::assertNull($this->em->getRepository(Category::class)->findOneBy(['name' => 'Brand new']));
    }

    public function testDeletingAsksForConfirmation(): void
    {
        $category = $this->data->category('Food & "Drinks"', $this->data->group());
        $empty = $this->data->group('Empty group');

        $button = $this->client->request('GET', '/settings/categories/'.$category->getId().'/edit')->filter('button[formaction$="/delete"]');
        self::assertSame('Delete Food & "Drinks"?', $button->attr('data-turbo-confirm'));
        self::assertSame('Delete category', $button->attr('data-confirm-label'));

        $form = $this->client->request('GET', '/settings/categories/?group='.$empty->getId())->filter('form[action$="/groups/'.$empty->getId().'/delete"]');
        self::assertSame('Delete Empty group?', $form->attr('data-turbo-confirm'));
    }

    public function testUsedCategoryAndNonEmptyGroupAreNotDeleted(): void
    {
        $sub = $this->data->subAccount($this->data->account());
        $this->data->setMain($sub);
        $group = $this->data->group('Protected group');
        $category = $this->data->category('Used category', $group);
        $this->data->transaction($sub, 'Shop', 100, $category);

        $this->client->request('POST', '/settings/categories/'.$category->getId().'/delete', ['_token' => $this->csrfToken('category-delete-'.$category->getId())]);
        $this->client->followRedirect();
        self::assertFlash('still used by 1 transactions');

        $this->client->request('POST', '/settings/categories/groups/'.$group->getId().'/delete', ['_token' => $this->csrfToken('category-group-delete-'.$group->getId())]);
        $this->client->followRedirect();
        self::assertFlash('Move or delete the categories of this group first.');
        self::assertNotNull($this->em->find(CategoryGroup::class, $group->getId()));
    }

    public function testNewGroupGetsAFreePaletteColour(): void
    {
        $this->client->request('POST', '/settings/categories/groups/new', ['_token' => $this->csrfToken('category-group-new')]);

        self::assertResponseRedirects();
        $group = $this->em->getRepository(CategoryGroup::class)->findOneBy([], ['id' => 'DESC']);
        self::assertSame('New group', $group->getName());
        self::assertContains($group->getColor(), \App\Lib\Manager\CategoryManager::PALETTE);
    }
}
