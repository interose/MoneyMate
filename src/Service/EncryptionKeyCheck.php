<?php

namespace App\Service;

use Doctrine\DBAL\Connection;

/**
 * AES-CTR has no integrity check: with a wrong APP_DB_ENCRYPTION_KEY decrypting just returns
 * garbage, and new credentials would quietly be stored under a second key. So the database
 * keeps a fingerprint of the key (an HMAC, it does not reveal the key) and EncryptionService
 * refuses to work with any other key.
 *
 * The first time (no fingerprint yet) the key is accepted only if every stored secret decrypts
 * to readable text; then its fingerprint is saved.
 */
class EncryptionKeyCheck
{
    public const SETTING = 'encryptionKeyCheck';
    private const STOCK_PASSWORD_SETTING = 'boersePublisherPw';

    public function __construct(private readonly Connection $connection)
    {
    }

    public static function fingerprint(string $rawKey): string
    {
        return base64_encode(hash_hmac('sha256', 'MoneyMate encryption key check', $rawKey, true));
    }

    /**
     * @throws EncryptionKeyMismatchException
     */
    public function verify(EncryptionService $crypto, string $fingerprint): void
    {
        $stored = $this->connection->fetchOne('SELECT value FROM setting WHERE name = ?', [self::SETTING]);
        if (false !== $stored) {
            if (!hash_equals($stored, $fingerprint)) {
                throw new EncryptionKeyMismatchException('APP_DB_ENCRYPTION_KEY is not the key this database was encrypted with.');
            }

            return;
        }

        foreach ($this->storedSecrets() as $cipherText) {
            if (!self::isReadable($crypto->decrypt($cipherText))) {
                throw new EncryptionKeyMismatchException('APP_DB_ENCRYPTION_KEY does not decrypt the stored bank credentials: it is not the key this database was encrypted with.');
            }
        }

        $this->connection->insert('setting', ['name' => self::SETTING, 'value' => $fingerprint]);
    }

    /**
     * @return list<string>
     */
    private function storedSecrets(): array
    {
        $secrets = $this->connection->fetchFirstColumn(
            'SELECT username FROM account UNION ALL SELECT password FROM account
             UNION ALL SELECT tan_mechanism FROM account UNION ALL SELECT tan_media_name FROM account
             UNION ALL SELECT value FROM setting WHERE name = ?',
            [self::STOCK_PASSWORD_SETTING],
        );

        return array_values(array_filter($secrets, static fn ($value) => null !== $value && '' !== $value));
    }

    /** Text a user typed: valid UTF-8 without control characters (garbage from a wrong key is neither) */
    private static function isReadable(?string $text): bool
    {
        return null !== $text && 1 === preg_match('/^[^\p{Cc}]*$/u', $text);
    }
}
