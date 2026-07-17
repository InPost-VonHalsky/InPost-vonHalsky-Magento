<?php
declare(strict_types=1);

namespace Inpost\VonHalsky\Console\Command;

use Inpost\VonHalsky\Cron\SyncPendingCommands;
use Inpost\VonHalsky\Model\ResourceModel\Offer\CollectionFactory as OfferCollectionFactory;
use Inpost\VonHalsky\Service\Api\OffersService;
use InpostApi\Model\CommandStatus;
use Magento\Framework\Console\Cli;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Helper\Table;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * Testing/diagnostic CLI for the asynchronous create-offer command synchronization.
 *
 * Read-only by default. Examples:
 *   bin/magento inpost:command:sync --list
 *   bin/magento inpost:command:sync --command-id=<uuid>
 *   bin/magento inpost:command:sync --offer-id=123
 *   bin/magento inpost:command:sync --run (triggers the full poller, mutating)
 */
class SyncCommandsCommand extends Command
{
    private const COMMAND_NAME = 'inpost:command:sync';
    private const OPT_COMMAND_ID = 'command-id';
    private const OPT_OFFER_ID = 'offer-id';
    private const OPT_LIST = 'list';
    private const OPT_RUN = 'run';

    public function __construct(
        private readonly OffersService $offersService,
        private readonly OfferCollectionFactory $offerCollectionFactory,
        private readonly SyncPendingCommands $syncPendingCommands
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->setName(self::COMMAND_NAME)
            ->setDescription('Test/diagnose async create-offer command synchronization')
            ->addOption(
                self::OPT_COMMAND_ID,
                null,
                InputOption::VALUE_REQUIRED,
                'Query the InPost command status endpoint for a specific command UUID (read-only)'
            )
            ->addOption(
                self::OPT_OFFER_ID,
                null,
                InputOption::VALUE_REQUIRED,
                'Show stored command bookkeeping and live API status for a single offer entity_id (read-only)'
            )
            ->addOption(
                self::OPT_LIST,
                null,
                InputOption::VALUE_NONE,
                'List offers currently in PENDING/FAILURE command status (read-only)'
            )
            ->addOption(
                self::OPT_RUN,
                null,
                InputOption::VALUE_NONE,
                'Run the full pending-commands poller (same logic as the cron; mutates data)'
            );

        parent::configure();
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        try {
            $commandId = $input->getOption(self::OPT_COMMAND_ID);
            if ($commandId !== null && $commandId !== '') {
                return $this->queryCommand($output, (string) $commandId);
            }

            $offerId = $input->getOption(self::OPT_OFFER_ID);
            if ($offerId !== null && $offerId !== '') {
                return $this->diagnoseOffer($output, (int) $offerId);
            }

            if ($input->getOption(self::OPT_RUN)) {
                return $this->runPoller($output);
            }

            // Default and --list: read-only listing
            return $this->listPending($output);

        } catch (\Exception $e) {
            $output->writeln("<error>✗ Error: {$e->getMessage()}</error>");
            if ($output->isVerbose()) {
                $output->writeln('');
                $output->writeln($e->getTraceAsString());
            }
            return Cli::RETURN_FAILURE;
        }
    }

    /**
     * Query the command-status endpoint for an arbitrary command UUID (read-only).
     */
    private function queryCommand(OutputInterface $output, string $commandId): int
    {
        $output->writeln("<info>Querying command status...</info>");
        $output->writeln("Command ID: {$commandId}");
        $output->writeln('');

        $response = $this->offersService->getOfferCommandStatus($commandId);

        if (!($response['success'] ?? false)) {
            $output->writeln("<error>✗ API call failed: " . ($response['error'] ?? 'Unknown error') . "</error>");
            return Cli::RETURN_FAILURE;
        }

        $details = $response['data'] ?? null;
        $status = ($details && method_exists($details, 'getStatus')) ? (string) $details->getStatus() : 'UNKNOWN';

        $output->writeln("HTTP status: " . ($response['status_code'] ?? 'n/a'));
        $output->writeln("Command status: " . $this->colorizeStatus($status));
        return Cli::RETURN_SUCCESS;
    }

    /**
     * Show a single offer's stored command fields and live API status (read-only).
     */
    private function diagnoseOffer(OutputInterface $output, int $offerEntityId): int
    {
        $collection = $this->offerCollectionFactory->create();
        $collection->addFieldToFilter('entity_id', $offerEntityId);
        /** @var \Inpost\VonHalsky\Model\Offer|null $offer */
        $offer = $collection->getFirstItem();

        if (!$offer || !$offer->getId()) {
            $output->writeln("<error>✗ Offer entity_id {$offerEntityId} not found</error>");
            return Cli::RETURN_FAILURE;
        }

        $output->writeln("<info>Offer #{$offerEntityId} command bookkeeping</info>");
        $output->writeln('');
        $output->writeln("Status (offer):       " . ($offer->getStatus() ?? 'null'));
        $output->writeln("InPost offer ID:      " . ($offer->getInpostOfferId() ?? 'null'));
        $output->writeln("InPost command ID:    " . ($offer->getInpostCommandId() ?? 'null'));
        $output->writeln("Command status (DB):  " . $this->colorizeStatus((string) $offer->getCommandStatus()));
        $output->writeln("Command retry count:  " . $offer->getCommandRetryCount());

        $commandId = $offer->getInpostCommandId();
        if (!$commandId) {
            $output->writeln('');
            $output->writeln("<comment>No command ID stored — nothing to poll for this offer.</comment>");
            return Cli::RETURN_SUCCESS;
        }

        $output->writeln('');
        $output->writeln("<info>Live API command status:</info>");
        return $this->queryCommand($output, (string) $commandId);
    }

    /**
     * List offers in PENDING/FAILURE command status (read-only).
     */
    private function listPending(OutputInterface $output): int
    {
        $collection = $this->offerCollectionFactory->create();
        $collection->addFieldToFilter(
            'command_status',
            ['in' => [CommandStatus::PENDING, CommandStatus::FAILURE]]
        );
        $collection->setOrder('updated_at', 'DESC');

        if ($collection->getSize() === 0) {
            $output->writeln("<info>No offers in PENDING/FAILURE command status.</info>");
            $output->writeln("<comment>Tip: use --run to trigger the poller, or --command-id=<uuid> to query a command directly.</comment>");
            return Cli::RETURN_SUCCESS;
        }

        $table = new Table($output);
        $table->setHeaders(['entity_id', 'offer status', 'command status', 'retry', 'inpost_command_id', 'inpost_offer_id']);
        foreach ($collection as $offer) {
            $table->addRow([
                $offer->getId(),
                $offer->getStatus(),
                $offer->getCommandStatus(),
                $offer->getCommandRetryCount(),
                $offer->getInpostCommandId(),
                $offer->getInpostOfferId(),
            ]);
        }
        $table->render();
        $output->writeln("<comment>Read-only view. Use --run to poll and finalize these commands.</comment>");
        return Cli::RETURN_SUCCESS;
    }

    /**
     * Trigger the full pending-commands poller (mutating; identical to the cron).
     */
    private function runPoller(OutputInterface $output): int
    {
        $output->writeln("<info>Running pending-commands poller (SyncPendingCommands)...</info>");
        $output->writeln('');
        $this->syncPendingCommands->execute();
        $output->writeln('');
        $output->writeln("<info>✓ Poller finished. See var/log/inpost_vonhalsky.log for per-offer details.</info>");
        return Cli::RETURN_SUCCESS;
    }

    private function colorizeStatus(string $status): string
    {
        return match ($status) {
            CommandStatus::SUCCESS => "<info>{$status}</info>",
            CommandStatus::FAILURE => "<error>{$status}</error>",
            CommandStatus::PENDING => "<comment>{$status}</comment>",
            default => $status !== '' ? $status : 'null',
        };
    }
}
