<?php
declare(strict_types=1);

namespace Inpost\VonHalsky\Console\Command;

use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Inpost\VonHalsky\Service\Sync\OrderSyncService;
use Inpost\VonHalsky\Helper\Config;
use Psr\Log\LoggerInterface;

class SyncOrdersCommand extends Command
{
    private const COMMAND_NAME = 'inpost:orders:sync';

    public function __construct(
        private readonly OrderSyncService $orderSyncService,
        private readonly Config $config,
        private readonly LoggerInterface $logger
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->setName(self::COMMAND_NAME)
            ->setDescription('Sync orders from VonHalsky API')
            ->addOption(
                'status',
                's',
                InputOption::VALUE_OPTIONAL,
                'Filter by order status'
            )
            ->addOption(
                'limit',
                'li',
                InputOption::VALUE_OPTIONAL,
                'Number of items to return per batch (default: 30)',
                30
            )
            ->addOption(
                'offset',
                'o',
                InputOption::VALUE_OPTIONAL,
                'Offset for pagination (default: 0)',
                0
            )
            ->addOption(
                'batch-mode',
                'b',
                InputOption::VALUE_NONE,
                'Enable batch mode to sync all orders with pagination'
            )
            ->addOption(
                'dry-run',
                'd',
                InputOption::VALUE_NONE,
                'Perform a dry run without saving orders'
            )
            ->addOption(
                'clean',
                'c',
                InputOption::VALUE_NONE,
                'Clean existing orders before sync (use with caution)'
            );
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        // Get language from configuration
        $language = $this->config->getDefaultLanguage();
        $orderStatus = $input->getOption('status');
        $limit = (int) $input->getOption('limit');
        $offset = (int) $input->getOption('offset');
        $batchMode = $input->getOption('batch-mode');
        $dryRun = $input->getOption('dry-run');
        $clean = $input->getOption('clean');

        $output->writeln("<info>Starting orders sync for language: {$language}</info>");
        
        if ($orderStatus) {
            $output->writeln("<info>Filtering by status: {$orderStatus}</info>");
        }

        if ($dryRun) {
            $output->writeln("<comment>DRY RUN MODE - Orders will be fetched but not saved</comment>");
        }

        if ($clean && !$dryRun) {
            $output->writeln("<comment>Cleaning existing orders for language: {$language}</comment>");
            $deleted = $this->orderSyncService->cleanOrdersByLanguage($language);
            $output->writeln("<info>Deleted {$deleted} existing orders</info>");
        }

        try {
            // Progress callback for console output
            $progressCallback = function ($processed, $orderData) use ($output): void {
                // Clear current line and overwrite
                $output->write(sprintf(
                    "\r\033[2K<info>Processed %d orders. Latest: %s (Status: %s)</info>",
                    $processed,
                    $orderData['id'] ?? 'Unknown',
                    $orderData['status'] ?? 'Unknown'
                ));
            };

            if ($batchMode) {
                // Sync all orders with pagination
                $result = $this->orderSyncService->syncAllOrdersForLanguage(
                    $language,
                    $orderStatus,
                    $limit,
                    $dryRun,
                    $progressCallback
                );
            } else {
                // Sync single batch
                $result = $this->orderSyncService->syncOrdersForLanguage(
                    $language,
                    $orderStatus,
                    $limit,
                    $offset,
                    $dryRun,
                    $progressCallback
                );
            }

            // Move to a new line after the live progress output
            $output->writeln('');

            $output->writeln(sprintf(
                '<info>Orders sync completed. Saved: %d, Errors: %d</info>',
                $result['saved'],
                $result['errors']
            ));

            // Show error details if any
            if ($result['errors'] > 0) {
                $output->writeln('<error>Error details:</error>');
                foreach ($result['error_details'] as $error) {
                    $output->writeln("<error>  - {$error}</error>");
                }
                return Command::FAILURE;
            }

            return Command::SUCCESS;

        } catch (\Exception $e) {
            $output->writeln(sprintf('<error>Orders sync failed: %s</error>', $e->getMessage()));
            $this->logger->error(sprintf('Orders sync failed: %s', $e->getMessage()));
            return Command::FAILURE;
        }
    }
}