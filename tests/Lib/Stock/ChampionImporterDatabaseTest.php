<?php

namespace App\Tests\Lib\Stock;

use App\Entity\StockChampion;
use App\Lib\Stock\ChampionImporter;
use App\Tests\Support\AppWebTestCase;

class ChampionImporterDatabaseTest extends AppWebTestCase
{
    private ?string $file = null;

    protected function tearDown(): void
    {
        if (null !== $this->file) {
            unlink($this->file);
        }
        parent::tearDown();
    }

    public function testAnImportReplacesTheTable(): void
    {
        $this->file = tempnam(sys_get_temp_dir(), 'champions');
        file_put_contents($this->file, iconv('UTF-8', 'ISO-8859-1', implode("\n", [
            'Name;WKN;Branche;GeoPAK10;Gewinnkonstanz;Verlustratio;Dividendenrendite;Kurs;GD200;Trend;Kommentar',
            'Müller AG;A0B1C2;Maschinenbau;12,29%;95,00%;0,50;2,10%;31,77;30,00;steigend;-',
            'Öko SE;D3E4F5;Energie;8,00%;80,00%;1,20;3,00%;1.180,00;1.100,00;fallend;-',
        ])));
        $importer = static::getContainer()->get(ChampionImporter::class);

        $importer->doImport($this->file);
        $importer->doImport($this->file);

        $names = array_map(fn (StockChampion $c) => $c->getName(), $this->em->getRepository(StockChampion::class)->findBy([], ['name' => 'ASC']));
        self::assertSame(['Müller AG', 'Öko SE'], $names);
    }
}
