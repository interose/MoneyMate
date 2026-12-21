<?php

namespace App\Command;

use App\Lib\Database\MysqlImporter;
use App\Lib\Database\SqliteSetupMiddleware;
use Doctrine\DBAL\Configuration;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\DriverManager;
use Doctrine\DBAL\Platforms\SQLitePlatform;
use Doctrine\DBAL\Tools\DsnParser;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

#[AsCommand(
    name: 'app:import-mysql',
    description: 'One-time move of the data from the old MySQL database into the SQLite database',
)]
final class ImportMysqlCommand extends Command
{
    public function __construct(
        private readonly MysqlImporter $importer,
        private readonly Connection $connection,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->setHelp(<<<'HELP'
The target is the database of DATABASE_URL: migrated ("make prepare-db") and empty.
The MySQL URL (mysql://user:password@host:3306/moneymate) is asked for without echo,
or taken from the environment variable MYSQL_IMPORT_URL. It is never printed.
APP_DB_ENCRYPTION_KEY must be the same as for the MySQL database, otherwise the bank
logins can't be decrypted afterwards.
HELP);
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);

        if (!$this->connection->getDatabasePlatform() instanceof SQLitePlatform) {
            $io->error('DATABASE_URL does not point to an SQLite database.');

            return Command::FAILURE;
        }

        $url = getenv('MYSQL_IMPORT_URL') ?: $io->askHidden('MySQL URL of the old database');
        if (!$url) {
            $io->error('No MySQL URL given.');

            return Command::FAILURE;
        }

        try {
            $source = DriverManager::getConnection((new DsnParser(['mysql' => 'pdo_mysql']))->parse($url));
            $source->getServerVersion();
        } catch (\Throwable) {
            // The message of the driver may contain the URL: leave it out.
            $io->error('Could not connect to the MySQL database. Check the URL.');

            return Command::FAILURE;
        }

        // Its own connection to the same file: the app's one logs and profiles every statement
        // in dev, which runs out of memory with tens of thousands of rows.
        $target = DriverManager::getConnection(
            $this->connection->getParams(),
            (new Configuration())->setMiddlewares([new SqliteSetupMiddleware()]),
        );

        $problems = $this->importer->check($source, $target);
        if ([] !== $problems) {
            $io->error('The import did not start.');
            $io->listing($problems);

            return Command::FAILURE;
        }

        $io->text('Copying…');
        $counts = $this->importer->import($source, $target);

        $rows = [];
        $mismatch = false;
        foreach ($counts as $table => $count) {
            $ok = $count['source'] === $count['target'];
            $mismatch = $mismatch || !$ok;
            $rows[] = [$table, $count['source'], $count['target'], $ok ? 'ok' : 'DIFFERENT'];
        }
        $io->table(['Table', 'MySQL', 'SQLite', ''], $rows);

        if ($mismatch) {
            $io->error('The row counts differ.');

            return Command::FAILURE;
        }

        $io->success('All rows copied. Check the app, then delete this command (doc/macos-app-plan.md, 1.8).');

        return Command::SUCCESS;
    }
}
