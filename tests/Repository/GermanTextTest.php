<?php

namespace App\Tests\Repository;

use App\Entity\Category;
use App\Entity\CategoryAssignmentRule;
use App\Entity\CategoryGroup;
use App\Entity\Transaction;
use App\Tests\Support\AppWebTestCase;

/**
 * Search and sorting with umlauts on SQLite (SqliteText through SqliteSetupMiddleware).
 */
class GermanTextTest extends AppWebTestCase
{
    public function testTransactionSearchIgnoresCaseAndAccents(): void
    {
        $sub = $this->data->subAccount($this->data->account());
        $this->data->transaction($sub, 'Ärzte Müller', 5000);
        $this->data->transaction($sub, 'Apotheke am Markt', 1200, null, null, 'debit', 'Rezept Straße 5');
        $repository = $this->em->getRepository(Transaction::class);

        $names = fn (string $query) => array_map(
            fn (Transaction $t) => $t->getName(),
            $repository->findBySearch($sub, 1, 2000, null, 'DESC', $query),
        );

        self::assertSame(['Ärzte Müller'], $names('ärzte'));
        self::assertSame(['Ärzte Müller'], $names('ARZTE'));
        self::assertSame(['Ärzte Müller'], $names('müller'));
        self::assertSame(['Apotheke am Markt'], $names('strasse'));
    }

    public function testRuleSearchFindsUmlauts(): void
    {
        $category = $this->data->category('Gesundheit');
        $this->data->rule('Ärztehaus', 'praxis', $category);
        $this->data->rule('Bäckerei', 'brot', $category);

        $rules = $this->em->getRepository(CategoryAssignmentRule::class)->findBySearch('ARZTEHAUS');

        self::assertSame(['Ärztehaus'], array_map(fn (CategoryAssignmentRule $r) => $r->getName(), $rules));
    }

    public function testNamesSortInGermanOrder(): void
    {
        foreach (['Zahnarzt', 'apotheke', 'Ärzte', 'Bäcker'] as $name) {
            $this->data->group('Sort '.$name);
            $this->data->category('Sort '.$name);
        }

        $groups = array_values(array_filter(
            array_map(fn (CategoryGroup $g) => $g->getName(), $this->em->getRepository(CategoryGroup::class)->findBy([], ['name' => 'ASC'])),
            fn (string $name) => str_starts_with($name, 'Sort '),
        ));
        $categories = $this->em->getConnection()->fetchFirstColumn("SELECT name FROM category WHERE name LIKE 'Sort %' ORDER BY name");

        $expected = ['Sort apotheke', 'Sort Ärzte', 'Sort Bäcker', 'Sort Zahnarzt'];
        self::assertSame($expected, $groups);
        self::assertSame($expected, $categories);
    }
}
