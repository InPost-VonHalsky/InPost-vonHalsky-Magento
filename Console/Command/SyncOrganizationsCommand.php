<?php
declare(strict_types=1);

namespace Inpost\VonHalsky\Console\Command;

use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Inpost\VonHalsky\Service\Api\Organization\OrganizationService;
use Magento\Framework\App\CacheInterface;
use Psr\Log\LoggerInterface;

class SyncOrganizationsCommand extends Command
{
    private const COMMAND_NAME = 'inpost:organizations:sync';

    public function __construct(
        private readonly OrganizationService $organizationService,
        private readonly CacheInterface $cache,
        private readonly LoggerInterface $logger
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->setName(self::COMMAND_NAME)
            ->setDescription('Sync organizations from VonHalsky API')
            ->addOption(
                'clear-cache',
                'c',
                InputOption::VALUE_NONE,
                'Clear organization cache before syncing'
            );
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $clearCache = $input->getOption('clear-cache');

        $output->writeln('<info>Starting organization sync from InPost API</info>');

        try {
            // Clear cache if requested
            if ($clearCache) {
                $output->writeln('<comment>Clearing organization cache...</comment>');
                $this->organizationService->clearCache();
            }

            // Sync organizations from API
            $output->writeln('<info>Fetching organizations from API...</info>');
            $synced = $this->organizationService->syncAllOrganizations();

            if ($synced === 0) {
                $output->writeln('<error>No organizations were synced. Check API connection and logs.</error>');
                return Command::FAILURE;
            }

            $output->writeln(sprintf(
                '<info>Successfully synced %d organization(s) to database</info>',
                $synced
            ));

            // Warm up cache for better performance
            $output->writeln('<info>Warming organization cache...</info>');
            $warmed = $this->organizationService->warmCache();
            $output->writeln(sprintf(
                '<info>Successfully warmed cache for %d organization(s)</info>',
                $warmed
            ));

            $this->logger->info('Organizations synced and cache warmed via console command', [
                'synced_count' => $synced,
                'warmed_count' => $warmed
            ]);

            return Command::SUCCESS;

        } catch (\Exception $e) {
            $output->writeln(sprintf(
                '<error>Error syncing organizations: %s</error>',
                $e->getMessage()
            ));

            $this->logger->error('Error in organization sync command', [
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString()
            ]);

            return Command::FAILURE;
        }
    }
}
