<?php
declare(strict_types=1);

namespace Inpost\VonHalsky\Console\Command;

use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Inpost\VonHalsky\Service\Offer\SendOfferService;
use Inpost\VonHalsky\Model\ResourceModel\Offer\CollectionFactory as OfferCollectionFactory;
use Psr\Log\LoggerInterface;

class SendOfferCommand extends Command
{
    private const COMMAND_NAME = 'inpost:offer:send';

    public function __construct(
        private readonly SendOfferService $sendOfferService,
        private readonly OfferCollectionFactory $offerCollectionFactory,
        private readonly LoggerInterface $logger
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->setName(self::COMMAND_NAME)
            ->setDescription('Send offers to InPost API (optionally with product images)')
            ->addOption(
                'offer-id',
                'o',
                InputOption::VALUE_OPTIONAL,
                'Specific offer entity ID to send'
            )
            ->addOption(
                'all',
                'a',
                InputOption::VALUE_NONE,
                'Send all offers'
            )
            ->addOption(
                'limit',
                'l',
                InputOption::VALUE_OPTIONAL,
                'Limit number of offers to send',
                10
            )
            ->addOption(
                'force',
                'f',
                InputOption::VALUE_NONE,
                'Force resend even if already sent (has inpost_offer_id)'
            )
            ->addOption(
                'dry-run',
                'd',
                InputOption::VALUE_NONE,
                'Preview offers without sending'
            )
            ->addOption(
                'skip-images',
                's',
                InputOption::VALUE_NONE,
                'Skip image uploads (send only offer data fields)'
            );
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $offerId = $input->getOption('offer-id');
        $all = $input->getOption('all');
        $limit = (int) $input->getOption('limit');
        $force = $input->getOption('force');
        $dryRun = $input->getOption('dry-run');
        $skipImages = $input->getOption('skip-images');

        $output->writeln('<info>InPost Offer Send Command</info>');
        if ($skipImages) {
            $output->writeln('<comment>Mode: Skip Images (only offer data will be sent)</comment>');
        }
        $output->writeln('');

        // Get offers based on options
        $offers = $this->getOffers($offerId, $all, $limit, $force, $output);

        if ($offers === []) {
            $output->writeln('<error>No offers found matching criteria</error>');
            return Command::FAILURE;
        }

        $output->writeln(sprintf('<info>Found %d offer(s) to send</info>', count($offers)));
        $output->writeln('');

        if ($dryRun) {
            $output->writeln('<comment>DRY RUN MODE - No offers will be sent</comment>');
            $this->displayOfferPreview($offers, $output);
            return Command::SUCCESS;
        }

        // Send each offer
        $successCount = 0;
        $failureCount = 0;
        $results = [];

        foreach ($offers as $offer) {
            $output->writeln(sprintf(
                '<info>[%d] Sending offer: %s (Product ID: %s)</info>',
                $offer->getId(),
                $offer->getInpostOfferId() ?: 'NEW',
                $offer->getData('product_id')
            ));

            try {
                $result = $this->sendOfferService->sendOffer($offer, $skipImages);

                if ($result['success']) {
                    $successCount++;
                    $output->writeln(sprintf('<info>✓ Success: %s</info>', $result['message']));
                } else {
                    $failureCount++;
                    $output->writeln(sprintf('<error>✗ Failed: %s</error>', $result['message']));
                }

                $results[] = [
                    'offer_id' => $offer->getId(),
                    'success' => $result['success'],
                    'message' => $result['message']
                ];

            } catch (\Exception $e) {
                $failureCount++;
                $output->writeln(sprintf('<error>✗ Exception: %s</error>', $e->getMessage()));
                $this->logger->error('Send offer command exception', [
                    'offer_id' => $offer->getId(),
                    'error' => $e->getMessage(),
                    'trace' => $e->getTraceAsString()
                ]);
            }

            $output->writeln('');
        }

        // Summary
        $output->writeln('<info>==========================================</info>');
        $output->writeln('<info>Summary:</info>');
        $output->writeln(sprintf('  Total offers processed: %d', count($offers)));
        $output->writeln(sprintf('  <info>✓ Successful: %d</info>', $successCount));
        $output->writeln(sprintf('  <error>✗ Failed: %d</error>', $failureCount));
        $output->writeln('<info>==========================================</info>');

        return $failureCount === 0 ? Command::SUCCESS : Command::FAILURE;
    }

    private function getOffers(
        ?string $offerId,
        bool $all,
        int $limit,
        bool $force,
        OutputInterface $output
    ): array {
        $collection = $this->offerCollectionFactory->create();

        // Always exclude draft offers (not ready to send)
        $collection->addFieldToFilter('status', ['neq' => 'draft']);

        if ($offerId) {
            // Specific offer by ID
            $collection->addFieldToFilter('entity_id', $offerId);
        } elseif (!$all) {
            // Default: only new offers without inpost_offer_id
            if (!$force) {
                $collection->addFieldToFilter('inpost_offer_id', ['null' => true]);
            }
            $collection->setPageSize($limit);
        } elseif (!$force) {
            // All offers
            $collection->addFieldToFilter('inpost_offer_id', ['null' => true]);
        }

        $collection->setOrder('entity_id', 'ASC');

        $offers = [];
        foreach ($collection as $offer) {
            $offers[] = $offer;
        }

        return $offers;
    }

    private function displayOfferPreview(array $offers, OutputInterface $output): void
    {
        $output->writeln('<comment>Offers that would be sent:</comment>');
        $output->writeln('');

        foreach ($offers as $offer) {
            $output->writeln(sprintf(
                '  [%d] Product ID: %s, InPost ID: %s, Status: %s',
                $offer->getId(),
                $offer->getData('product_id') ?: 'N/A',
                $offer->getInpostOfferId() ?: 'NEW',
                $offer->getData('status') ?: 'draft'
            ));
        }

        $output->writeln('');
    }
}
