<?php

namespace App\Service;

/**
 * The app runs with another APP_DB_ENCRYPTION_KEY than the one the database was encrypted with.
 * The message never contains the key.
 */
final class EncryptionKeyMismatchException extends \RuntimeException
{
}
