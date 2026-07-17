<?php
declare(strict_types=1);

namespace Inpost\VonHalsky\Console\Command;

use Inpost\VonHalsky\Service\Sync\CategorySyncService;
use Inpost\VonHalsky\Helper\Config;
use Psr\Log\LoggerInterface;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

class SyncCategoriesCommand extends Command
{
    private const COMMAND_NAME = 'inpost:categories:sync';

    public function __construct(
        private readonly CategorySyncService $categorySyncService,
        private readonly Config $config,
        private readonly LoggerInterface $logger
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->setName(self::COMMAND_NAME)
            ->setDescription('Sync categories from VonHalsky API')
            ->addOption(
                'category-id',
                null,
                InputOption::VALUE_OPTIONAL,
                'Sync only a specific category by InPost Category ID',
                null
            )
            ->addOption(
                'clean',
                'c',
                InputOption::VALUE_NONE,
                'Clean existing categories before sync'
            )
            ->addOption(
                'dry-run',
                'd',
                InputOption::VALUE_NONE,
                'Perform a dry run without saving to database'
            )
            ->addOption(
                'debug',
                null,
                InputOption::VALUE_NONE,
                'Enable debug logging for troubleshooting'
            )
            ->addOption(
                'skip-attributes',
                null,
                InputOption::VALUE_NONE,
                'Skip attribute sync for leaf categories (categories only)'
            )
            ->addOption(
                'parallel',
                'p',
                InputOption::VALUE_OPTIONAL,
                'Number of parallel workers for attribute sync (default: 4)',
                '4'
            );
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        // Get language from configuration
        $language = $this->config->getDefaultLanguage();
        $categoryId = $input->getOption('category-id');
        $clean = $input->getOption('clean');
        $dryRun = $input->getOption('dry-run');
        $debug = $input->getOption('debug');
        $skipAttributes = $input->getOption('skip-attributes');
        $parallel = max(1, (int)$input->getOption('parallel'));

        if ($categoryId) {
            $output->writeln("<info>Starting category sync for specific category: {$categoryId}, language: {$language}</info>");
        } else {
            $output->writeln("<info>Starting category sync for language: {$language}</info>");
        }

        if ($dryRun) {
            $output->writeln("<comment>DRY RUN MODE - No changes will be saved</comment>");
        }

        if ($debug) {
            $output->writeln("<comment>DEBUG MODE - Detailed logging enabled</comment>");
        }

        if ($skipAttributes) {
            $output->writeln("<comment>SKIP ATTRIBUTES MODE - Only categories will be synced, attributes skipped</comment>");
        }

        if ($parallel > 1 && !$skipAttributes) {
            $output->writeln("<comment>PARALLEL MODE - Using {$parallel} workers for attribute sync</comment>");
        }

        try {
            // Clean existing categories if requested
            if ($clean && !$dryRun) {
                $output->writeln('<info>Cleaning existing categories...</info>');
                $deleted = $this->categorySyncService->cleanCategoriesByLanguage($language);
                $output->writeln("<info>Deleted {$deleted} existing categories</info>");
            }

            // Sync categories using the service
            $output->writeln('<info>Fetching and processing categories from API...</info>');

            $progressCallback = function ($processed) use ($output): void {
                // Clear current line and overwrite to simulate live progress update
                $output->write(sprintf("\r\033[2K<info>Processed %d categories...</info>", $processed));
            };

            $result = $this->categorySyncService->syncCategoriesForLanguage(
                $language,
                null,
                $dryRun,
                $progressCallback,
                $debug,
                $skipAttributes,
                $categoryId,
                $parallel
            );

            // Move to a new line after the live progress output
            $output->writeln('');

            $output->writeln(sprintf(
                '<info>Sync completed. Saved: %d, Errors: %d</info>',
                $result['saved'],
                $result['errors']
            ));

            if ($result['errors'] > 0) {
                return Command::FAILURE;
            }

            return Command::SUCCESS;

        } catch (\Exception $e) {
            $output->writeln(sprintf('<error>Sync failed: %s</error>', $e->getMessage()));
            $this->logger->error(sprintf('Category sync failed: %s', $e->getMessage()));
            return Command::FAILURE;
        }
    }
}