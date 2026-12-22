<?php

namespace App\Command;

use App\Service\EncryptionKeyCheck;
use App\Service\EncryptionKeyMismatchException;
use App\Service\EncryptionService;
use Doctrine\DBAL\Connection;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

#[AsCommand(
    name: 'app:encryption-key:check',
    description: 'Checks that APP_DB_ENCRYPTION_KEY is the key of this database (stores its fingerprint the first time)',
)]
final class EncryptionKeyCheckCommand extends Command
{
    public function __construct(
        private readonly EncryptionService $encryption,
        private readonly Connection $connection,
    ) {
        parent::__construct();
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $first = false === $this->connection->fetchOne('SELECT value FROM setting WHERE name = ?', [EncryptionKeyCheck::SETTING]);

        try {
            $this->encryption->encrypt('key check');
        } catch (EncryptionKeyMismatchException $e) {
            $io->error([$e->getMessage(), 'Nothing was changed. Start MoneyMate with the original key.']);

            return Command::FAILURE;
        }

        $io->success($first
            ? 'The key decrypts every stored credential. Its fingerprint is stored now: MoneyMate refuses any other key from here on.'
            : 'The key matches this database.');

        return Command::SUCCESS;
    }
}
