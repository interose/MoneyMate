<?php

namespace App\Lib\Database;

use Doctrine\DBAL\Platforms\AbstractPlatform;
use Doctrine\DBAL\Types\DecimalType;

/**
 * SQLite has no decimal type: it keeps NUMERIC values as integer or float and returns
 * 0.000001 as "1.0E-6", which breaks |decimal and the forms. This type hands them to PHP
 * as plain decimal strings ("0.000001", "1.5", "3"). Precision is that of a float, about
 * 15 significant digits: plenty for quantities, prices and TER.
 *
 * Replaces Doctrine's "decimal" type (config/packages/doctrine.yaml).
 */
final class SqliteDecimalType extends DecimalType
{
    public function convertToPHPValue(mixed $value, AbstractPlatform $platform): ?string
    {
        if (null === $value) {
            return null;
        }
        if (is_string($value) && !preg_match('/[eE]/', $value)) {
            return $value;
        }

        $plain = rtrim(sprintf('%.12F', (float) $value), '0');

        return '-0' === rtrim($plain, '.') ? '0' : rtrim($plain, '.');
    }
}
