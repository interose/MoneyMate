<?php

namespace App\Command;

use App\Lib\Market\PriceUpdater;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * Daily closes of all depot securities and the benchmark, e.g. from cron once a day after market close.
 */
#[AsCommand(name: 'app:prices:update', description: 'Fetch missing daily closes of all depot securities and the benchmark')]
class PriceUpdateCommand extends Command
{
    public function __construct(private readonly PriceUpdater $updater)
    {
        parent::__construct();
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $stats = $this->updater->updateAll();

        $io->success(sprintf('%d prices stored for %d securities.', $stats['prices'], $stats['securities']));
        if ($stats['unknown']) {
            $io->note('No symbol found for: '.implode(', ', $stats['unknown']).'. Enter one on the position page (Edit).');
        }
        if ($stats['rateLimited']) {
            $io->warning(sprintf('Yahoo Finance refuses requests at the moment (HTTP 429); stopped, %d securities still missing. Try again later.', count($stats['failed'])));
        } elseif ($stats['failed']) {
            $io->warning('Failed (see log): '.implode(', ', $stats['failed']));
        }

        return $stats['failed'] && 0 === $stats['securities'] ? Command::FAILURE : Command::SUCCESS;
    }
}
