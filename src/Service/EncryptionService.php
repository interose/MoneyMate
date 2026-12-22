<?php

namespace App\Service;

use Symfony\Contracts\Service\ResetInterface;

class EncryptionService implements ResetInterface
{
    private string $cipher = 'aes-256-ctr';
    private string $encryptionKey;
    private bool $keyChecked = false;

    /**
     * @param EncryptionKeyCheck|null $keyCheck the app always has one (wired by autowiring): the
     *                                          key must be the one the database was encrypted with
     */
    public function __construct(string $encryptionKey, private readonly ?EncryptionKeyCheck $keyCheck = null)
    {
        $this->encryptionKey = hash('sha256', $encryptionKey, true);
    }

    /** Checked again on every request: the database file could have been replaced in between */
    public function reset(): void
    {
        $this->keyChecked = false;
    }

    /**
     * @throws EncryptionKeyMismatchException
     */
    private function checkKey(): void
    {
        if ($this->keyChecked || null === $this->keyCheck) {
            return;
        }

        // set first: verify() decrypts the stored secrets through this service
        $this->keyChecked = true;
        try {
            $this->keyCheck->verify($this, EncryptionKeyCheck::fingerprint($this->encryptionKey));
        } catch (\Throwable $e) {
            $this->keyChecked = false;

            throw $e;
        }
    }

    /**
     * @throws \Exception
     */
    public function encrypt(?string $plainText): ?string
    {
        if (null === $plainText) {
            return null;
        }
        $this->checkKey();

        $ivLength = openssl_cipher_iv_length($this->cipher);
        $initVector = random_bytes($ivLength);

        $encryptedText = openssl_encrypt($plainText, $this->cipher, $this->encryptionKey, 0, $initVector);

        return base64_encode($initVector.$encryptedText);
    }

    public function decrypt(?string $cipherText): ?string
    {
        if (null === $cipherText) {
            return null;
        }
        $this->checkKey();

        $decoded = base64_decode($cipherText);
        $ivLength = openssl_cipher_iv_length($this->cipher);

        $initVector = substr($decoded, 0, $ivLength);
        $encryptedText = substr($decoded, $ivLength);

        $decrypted = openssl_decrypt($encryptedText, $this->cipher, $this->encryptionKey, 0, $initVector);

        return false !== $decrypted ? $decrypted : null;
    }
}
