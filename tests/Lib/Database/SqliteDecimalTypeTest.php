<?php

namespace App\Tests\Lib\Database;

use App\Config\AssetType;
use App\Entity\Asset;
use App\Entity\HoldingSnapshot;
use App\Lib\Database\SqliteDecimalType;
use App\Tests\Support\AppWebTestCase;
use App\Twig\MoneyExtension;
use Doctrine\DBAL\Platforms\SQLitePlatform;

class SqliteDecimalTypeTest extends AppWebTestCase
{
    /**
     * @dataProvider valueProvider
     */
    public function testHandsOutPlainDecimals(mixed $fromSqlite, ?string $expected): void
    {
        self::assertSame($expected, (new SqliteDecimalType())->convertToPHPValue($fromSqlite, new SQLitePlatform()));
    }

    public static function valueProvider(): iterable
    {
        yield 'exponent' => ['1.0E-6', '0.000001'];
        yield 'small exponent with digits' => ['1.5E-5', '0.000015'];
        yield 'negative exponent value' => ['-2.5E-6', '-0.0000025'];
        yield 'float' => [0.1234, '0.1234'];
        yield 'plain string stays' => ['1.5', '1.5'];
        yield 'integer stays' => ['3', '3'];
        yield 'zero' => [0.0, '0'];
        yield 'null' => [null, null];
    }

    public function testFractionalQuantityRoundTrip(): void
    {
        $asset = (new Asset())->setIsin('IE00B4L5Y983')->setName('Decimal test ETF')->setType(AssetType::ETF)->setTer('0.20');
        $snapshot = (new HoldingSnapshot())
            ->setSubAccount($this->data->subAccount($this->data->account(), 'DE89370400440532013000'))
            ->setAsset($asset)
            ->setDate(new \DateTimeImmutable('2026-12-01'))
            ->setQuantity('0.000001')
            ->setPrice('123.4567')
            ->setValue(0)
            ->setFetchedAt(new \DateTimeImmutable());
        $this->em->persist($asset);
        $this->em->persist($snapshot);
        $this->em->flush();

        $loaded = $this->reload($snapshot);

        self::assertSame('0.000001', $loaded->getQuantity());
        self::assertSame('123.4567', $loaded->getPrice());
        self::assertSame('0.2', $loaded->getAsset()->getTer());
        self::assertSame('0,000001', (new MoneyExtension())->decimal($loaded->getQuantity()));
    }
}
