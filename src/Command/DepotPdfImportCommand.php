<?php

namespace App\Command;

use App\Config\SubAccountUsage;
use App\Lib\Depot\IngPdfImporter;
use App\Repository\SubAccountRepository;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

#[AsCommand(
    name: 'app:depot:import-pdf',
    description: 'One-off import of ING depot PDFs (buys, sells, dividends) as manual bookings',
)]
class DepotPdfImportCommand extends Command
{
    public function __construct(
        private readonly IngPdfImporter $importer,
        private readonly SubAccountRepository $subAccountRepository,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addArgument('dir', InputArgument::REQUIRED, 'Folder with the PDFs (searched recursively)')
            ->addOption('depot', null, InputOption::VALUE_REQUIRED, 'SubAccount id of the depot; needed when there is more than one')
            ->addOption('dry-run', null, InputOption::VALUE_NONE, 'Only show what would be imported')
            ->addOption('all', null, InputOption::VALUE_NONE, 'List skipped and duplicate files too');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $dir = $input->getArgument('dir');
        if (!is_dir($dir)) {
            $io->error('Folder not found.');

            return Command::FAILURE;
        }

        $depots = $input->getOption('depot')
            ? array_filter([$this->subAccountRepository->find($input->getOption('depot'))])
            : $this->subAccountRepository->findBy(['usage' => SubAccountUsage::DEPOT]);
        if (1 !== \count($depots) || SubAccountUsage::DEPOT !== reset($depots)->getUsage()) {
            $io->error('Pick exactly one depot with --depot=<id>.');

            return Command::FAILURE;
        }
        $depot = reset($depots);

        $files = [];
        foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($dir, \FilesystemIterator::SKIP_DOTS)) as $file) {
            if (preg_match('/_(Abrechnung_(Kauf|Verkauf)|Ertragsabrechnung)_.*\.pdf$/i', $file->getFilename())) {
                $files[] = $file->getPathname();
            }
        }
        sort($files);

        $dryRun = (bool) $input->getOption('dry-run');
        $rows = $this->importer->import($depot, $files, $dryRun);

        $counts = [];
        $table = [];
        foreach ($rows as $row) {
            $status = explode(':', $row['status'])[0];
            $counts[$status] = ($counts[$status] ?? 0) + 1;
            if ('new' !== $status && !str_starts_with($status, 'error') && !$input->getOption('all')) {
                continue;
            }
            $b = $row['booking'];
            $table[] = [
                $row['status'],
                $b ? $b['date']->format('Y-m-d') : '',
                $b ? $b['type']->label() : '',
                $b['isin'] ?? '',
                $b ? mb_strimwidth((string) $b['name'], 0, 30, '…') : basename($row['file']),
                $b['quantity'] ?? '',
                $b ? number_format($b['amount'] / 100, 2, ',', '.') : '',
            ];
        }
        $io->table(['Status', 'Date', 'Type', 'ISIN', 'Name / file', 'Qty', 'EUR'], $table);
        ksort($counts);
        $io->listing(array_map(static fn ($k, $v) => "$k: $v", array_keys($counts), $counts));
        $dryRun
            ? $io->note(\sprintf('Dry run for depot #%d, nothing saved.', $depot->getId()))
            : $io->success(\sprintf('%d bookings imported into depot #%d.', $counts['new'] ?? 0, $depot->getId()));

        return Command::SUCCESS;
    }
}
