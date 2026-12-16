<?php

namespace App\Tests\Lib\Depot;

use App\Config\AssetTransactionType;
use App\Config\SubAccountUsage;
use App\Entity\Asset;
use App\Entity\AssetTransaction;
use App\Lib\Depot\IngPdfImporter;
use App\Tests\Support\AppWebTestCase;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Component\Console\Tester\CommandTester;

/**
 * Invented documents in the ING layout, written as tiny PDFs.
 */
class IngPdfImporterTest extends AppWebTestCase
{
    private string $dir;

    protected function setUp(): void
    {
        parent::setUp();
        $this->dir = sys_get_temp_dir().'/mm_pdf_'.bin2hex(random_bytes(6));
        mkdir($this->dir);
    }

    protected function tearDown(): void
    {
        array_map('unlink', glob($this->dir.'/*'));
        rmdir($this->dir);
        parent::tearDown();
    }

    public function testParse(): void
    {
        $buy = IngPdfImporter::parse($this->order('Kauf', '1001.01', '1.234,56'));
        self::assertSame(AssetTransactionType::BUY, $buy['type']);
        self::assertSame('1001.01', $buy['order']);
        self::assertSame('IE00B4L5Y983', $buy['isin']);
        self::assertSame('A0RPWH', $buy['wkn']);
        self::assertSame('2022-03-15', $buy['date']->format('Y-m-d'));
        self::assertSame('1012.500000', $buy['quantity']);
        self::assertSame(123456, $buy['amount']);

        $dividend = IngPdfImporter::parse("Dividendengutschrift\nISIN (WKN) US5949181045 (870747)\nNominale 9,00 Stück\nZahltag 10.06.2022\nGesamtbetrag zu Ihren Gunsten EUR 4,20");
        self::assertSame(AssetTransactionType::DIVIDEND, $dividend['type']);
        self::assertNull($dividend['quantity']);
        self::assertSame(420, $dividend['amount']);

        self::assertSame('skipped: Vorabpauschale', IngPdfImporter::parse("Vorabpauschale\n"));
        self::assertSame('skipped: unknown document', IngPdfImporter::parse('Kontoauszug'));
        self::assertSame('error: no amount', IngPdfImporter::parse("Wertpapierabrechnung Kauf\nISIN (WKN) IE00B4L5Y983 (A0RPWH)"));
    }

    public function testCommandImportsOnceAndSkipsCancelledAndKnownBookings(): void
    {
        $depot = $this->data->subAccount($this->data->account(), usage: SubAccountUsage::DEPOT);
        $this->pdf('1_Abrechnung_Kauf_a.pdf', $this->order('Kauf', '1001.01', '1.234,56'));
        $this->pdf('2_Abrechnung_Kauf_b.pdf', $this->order('Kauf', '1002.01', '50,00'));
        $this->pdf('3_Abrechnung_Kauf_storno.pdf', "Storno\u{00A0}der\u{00A0}Ordernummer\u{00A0}1002.01\n".$this->order('Kauf', '1004.01', '50,00'));
        $this->pdf('4_Abrechnung_Verkauf_c.pdf', $this->order('Verkauf', '1003.01', '99,10'));
        $this->pdf('Kontoauszug.pdf', 'Kontoauszug');

        self::assertStringContainsString('new: 2', $this->runImport($depot->getId(), true));
        self::assertCount(0, $this->em->getRepository(AssetTransaction::class)->findBy(['depot' => $depot->getId()]), 'a dry run saves nothing');

        $output = $this->runImport($depot->getId());
        self::assertStringContainsString('cancelled: 1', $output);
        self::assertStringContainsString('2 bookings imported', $output);

        $bookings = $this->em->getRepository(AssetTransaction::class)->findBy(['depot' => $depot->getId()], ['amount' => 'DESC']);
        self::assertSame([123456, 9910], array_map(fn ($b) => $b->getAmount(), $bookings));
        self::assertSame([AssetTransactionType::BUY, AssetTransactionType::SELL], array_map(fn ($b) => $b->getType(), $bookings));
        self::assertTrue($bookings[0]->isManual());
        self::assertInstanceOf(Asset::class, $bookings[0]->getAsset());
        self::assertSame('IE00B4L5Y983', $bookings[0]->getAsset()->getIsin());

        self::assertStringContainsString('duplicate (db): 2', $this->runImport($depot->getId()), 'a second run imports nothing');
    }

    private function runImport(int $depotId, bool $dryRun = false): string
    {
        $tester = new CommandTester((new Application(static::$kernel))->find('app:depot:import-pdf'));
        $tester->execute(['dir' => $this->dir, '--depot' => $depotId, '--dry-run' => $dryRun, '--all' => true]);
        $tester->assertCommandIsSuccessful($tester->getDisplay());

        return $tester->getDisplay();
    }

    private function order(string $type, string $number, string $amount): string
    {
        $direction = 'Kauf' === $type ? 'Lasten' : 'Gunsten';

        return "Wertpapierabrechnung {$type}\nOrdernummer {$number}\nISIN (WKN) IE00B4L5Y983 (A0RPWH)\nWertpapierbezeichnung Test World ETF\nNominale Stück 1.012,50\nValuta 15.03.2022\nEndbetrag zu Ihren {$direction} EUR {$amount}";
    }

    private function pdf(string $name, string $text): void
    {
        $stream = "BT /F1 10 Tf 50 750 Td\n";
        foreach (explode("\n", $text) as $line) {
            $line = str_replace(['\\', '(', ')'], ['\\\\', '\\(', '\\)'], mb_convert_encoding($line, 'Windows-1252', 'UTF-8'));
            $stream .= "({$line}) Tj 0 -14 Td\n";
        }
        $stream .= 'ET';
        $objects = [
            '<< /Type /Catalog /Pages 2 0 R >>',
            '<< /Type /Pages /Kids [3 0 R] /Count 1 >>',
            '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 595 842] /Contents 4 0 R /Resources << /Font << /F1 5 0 R >> >> >>',
            '<< /Length '.strlen($stream)." >>\nstream\n{$stream}\nendstream",
            '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica /Encoding /WinAnsiEncoding >>',
        ];
        $pdf = "%PDF-1.4\n";
        $xref = "xref\n0 6\n0000000000 65535 f \n";
        foreach ($objects as $i => $object) {
            $xref .= sprintf("%010d 00000 n \n", strlen($pdf));
            $pdf .= ($i + 1)." 0 obj\n{$object}\nendobj\n";
        }
        $start = strlen($pdf);
        file_put_contents($this->dir.'/'.$name, $pdf.$xref."trailer\n<< /Size 6 /Root 1 0 R >>\nstartxref\n{$start}\n%%EOF\n");
    }
}
