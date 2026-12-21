<?php

namespace App\Tests\Lib\Database;

use App\Lib\Database\SqliteText;
use PHPUnit\Framework\TestCase;

class SqliteTextTest extends TestCase
{
    /**
     * @dataProvider likeProvider
     */
    public function testLike(string $pattern, string $value, ?string $escape, int $expected): void
    {
        self::assertSame($expected, SqliteText::like($pattern, $value, $escape));
    }

    public static function likeProvider(): iterable
    {
        yield 'umlaut, other case' => ['%ärzte%', 'Ärzte Müller', null, 1];
        yield 'without umlaut finds umlaut' => ['%arzte%', 'Ärzte Müller', null, 1];
        yield 'umlaut finds umlaut in the middle' => ['%MÜLLER%', 'Ärzte Müller', null, 1];
        yield 'sharp s equals ss' => ['%strasse%', 'Hauptstraße 1', null, 1];
        yield 'letters without decomposition' => ['%orsted%', 'Ørsted A/S', null, 1];
        yield 'no match' => ['%apotheke%', 'Ärzte Müller', null, 0];
        yield 'whole value without %' => ['rewe', 'REWE', null, 1];
        yield 'whole value is not contains' => ['rewe', 'REWE Markt', null, 0];
        yield 'underscore is one character' => ['a_c', 'abc', null, 1];
        yield 'regex characters are literal' => ['%(1+1)%', 'Rechnung (1+1) Euro', null, 1];
        yield 'escaped percent is literal' => ['%5\%%', 'Rabatt 5% heute', '\\', 1];
        yield 'escaped percent does not match others' => ['%5\%%', 'Rabatt 50 heute', '\\', 0];
        yield 'escaped underscore is literal' => ['sqlite\_%', 'sqlite_sequence', '\\', 1];
        yield 'escaped underscore does not match others' => ['sqlite\_%', 'sqliteXsequence', '\\', 0];
        yield 'line breaks in the value' => ['%miete%', "Dauerauftrag\nMiete Januar", null, 1];
    }

    public function testLikeWithNullIsNull(): void
    {
        self::assertNull(SqliteText::like('%a%', null));
        self::assertNull(SqliteText::like(null, 'a'));
    }

    public function testGermanOrder(): void
    {
        $names = ['Zahnarzt', 'apotheke', 'Ärzte Müller', 'ärzte klein', 'Bäcker', 'Straße', 'Arbeit'];

        usort($names, SqliteText::compare(...));

        self::assertSame(['apotheke', 'Arbeit', 'ärzte klein', 'Ärzte Müller', 'Bäcker', 'Straße', 'Zahnarzt'], $names);
    }

    public function testEqualityStaysExact(): void
    {
        self::assertSame(0, SqliteText::compare('Miete', 'Miete'));
        self::assertNotSame(0, SqliteText::compare('Miete', 'miete'));
        self::assertNotSame(0, SqliteText::compare('Ärzte', 'Arzte'));
    }
}
