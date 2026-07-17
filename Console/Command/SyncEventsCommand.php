<?php
declare(strict_types=1);

namespace Inpost\VonHalsky\Console\Command;

use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Inpost\VonHalsky\Service\Sync\EventSyncService;
use Inpost\VonHalsky\Helper\Config;
use Psr\Log\LoggerInterface;

class SyncEventsCommand extends Command
{
    private const COMMAND_NAME = 'inpost:events:sync';

    public function __construct(
        private readonly EventSyncService $eventSyncService,
        private readonly Config $config,
        private readonly LoggerInterface $logger
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->setName(self::COMMAND_NAME)
            ->setDescription('Sync events from VonHalsky API')
            ->addOption(
                'until-id',
                'u',
                InputOption::VALUE_OPTIONAL,
                'Event ID to fetch events until (exclusive)'
            )
            ->addOption(
                'limit',
                'li',
                InputOption::VALUE_OPTIONAL,
                'Number of items to return (omit to use API default)',
                null
            )
            ->addOption(
                'type',
                null,
                InputOption::VALUE_OPTIONAL,
                'Event sync type: offer, order, or both (default: both)',
                'both'
            )
            ->addOption(
                'dry-run',
                'd',
                InputOption::VALUE_NONE,
                'Perform a dry run without processing events'
            );
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        // Get language from configuration
        $language = $this->config->getDefaultLanguage();
        $untilId = $input->getOption('until-id');
        $limit = $input->getOption('limit') !== null ? (int) $input->getOption('limit') : null;
        $syncType = $input->getOption('type');
        $dryRun = $input->getOption('dry-run');

        $output->writeln("<info>Starting events sync for language: {$language}</info>");
        $output->writeln("<info>Sync type: {$syncType}</info>");

        if ($dryRun) {
            $output->writeln("<comment>DRY RUN MODE - Events will be fetched but not processed</comment>");
        }

        try {
            // Progress callback for console output
            $progressCallback = function ($type, $processed, $eventData) use ($output): void {
                $eventType = $type === 'offer'
                    ? ($eventData['offerEventType'] ?? 'Unknown')
                    : ($eventData['orderEventType'] ?? 'Unknown');

                // Output each processed event on a new line
                $output->writeln(sprintf(
                    "<info>Processed %s event: %s (ID: %s)</info>",
                    $type,
                    $eventType,
                    $eventData['id'] ?? 'No ID'
                ));
            };

            // Sync events using the service
            $result = $this->eventSyncService->syncEventsForLanguage(
                $language,
                $syncType,
                $untilId,
                $limit,
                $dryRun,
                $progressCallback
            );

            // No need for extra newline since we're using writeln for each event

            $totalProcessed = $result['offer_events'] + $result['order_events'];

            $output->writeln(sprintf(
                '<info>Events sync completed. Offer events: %d, Order events: %d, Errors: %d</info>',
                $result['offer_events'],
                $result['order_events'],
                $result['errors']
            ));

            if ($result['errors'] > 0) {
                return Command::FAILURE;
            }

            return Command::SUCCESS;

        } catch (\Exception $e) {
            $output->writeln(sprintf('<error>Events sync failed: %s</error>', $e->getMessage()));
            $this->logger->error(sprintf('Events sync failed: %s', $e->getMessage()));
            return Command::FAILURE;
        }
    }
}