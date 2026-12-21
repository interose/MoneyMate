<?php

namespace App\Lib\Database;

/**
 * German text rules for SQLite, which by itself only knows ASCII:
 * - like(): LIKE that ignores case and accents, ß = ss ("arzte" finds "Ärzte", like MySQL's *_ai_ci before)
 * - compare(): the NOCASE collation in German order ("apotheke", "Ärzte", "Zahnarzt")
 *
 * Registered on every connection by SqliteSetupMiddleware.
 */
final class SqliteText
{
    /** Letters without a decomposition into base letter + accent. */
    private const LETTERS = ['ß' => 'ss', 'ø' => 'o', 'æ' => 'ae', 'œ' => 'oe', 'ł' => 'l', 'đ' => 'd'];

    private static ?\Collator $collator = null;

    /** @var array<string, string> regex per LIKE pattern: SQLite calls like() once per row */
    private static array $patterns = [];

    public static function fold(string $text): string
    {
        if (!preg_match('/[^\x00-\x7F]/', $text)) {
            return strtolower($text);
        }
        // Split letters from their accents (Ä = A + ¨), drop the accents, lowercase. A transliterator
        // would cover more scripts but is about ten times slower, and like() runs once per row.
        $text = preg_replace('/\p{Mn}+/u', '', \Normalizer::normalize($text, \Normalizer::FORM_D));

        return strtr(mb_strtolower($text), self::LETTERS);
    }

    /**
     * SQLite calls like(pattern, value[, escape]) for "value LIKE pattern [ESCAPE escape]".
     */
    public static function like(?string $pattern, ?string $value, ?string $escape = null): ?int
    {
        if (null === $pattern || null === $value) {
            return null;
        }

        $key = $pattern."\0".$escape;
        if (!isset(self::$patterns[$key])) {
            if (count(self::$patterns) >= 100) {
                self::$patterns = [];
            }
            self::$patterns[$key] = self::toRegex($pattern, $escape);
        }

        return (int) preg_match(self::$patterns[$key], self::fold($value));
    }

    private static function toRegex(string $pattern, ?string $escape): string
    {
        $regex = '';
        $chars = mb_str_split(self::fold($pattern));
        for ($i = 0, $n = count($chars); $i < $n; ++$i) {
            $char = $chars[$i];
            if (null !== $escape && $char === $escape && $i + 1 < $n) {
                $regex .= preg_quote($chars[++$i], '/');
            } elseif ('%' === $char) {
                $regex .= '.*';
            } elseif ('_' === $char) {
                $regex .= '.';
            } else {
                $regex .= preg_quote($char, '/');
            }
        }

        return '/^'.$regex.'$/su';
    }

    public static function compare(string $a, string $b): int
    {
        self::$collator ??= new \Collator('de_DE');

        return self::$collator->compare($a, $b);
    }
}
