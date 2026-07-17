<?php
declare(strict_types=1);

namespace Inpost\VonHalsky\Console\Command;

use Inpost\VonHalsky\Service\Offer\OfferUpdateService;
use Magento\Framework\Console\Cli;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

class RefreshOfferCommand extends Command
{
    private const COMMAND_NAME = 'inpost:offer:refresh';
    private const ARG_INPOST_OFFER_ID = 'inpost_offer_id';

    public function __construct(
        private readonly OfferUpdateService $offerUpdateService
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->setName(self::COMMAND_NAME)
            ->setDescription('Refresh offer data from InPost API')
            ->addArgument(
                self::ARG_INPOST_OFFER_ID,
                InputArgument::REQUIRED,
                'InPost Offer ID (UUID)'
            );

        parent::configure();
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $inpostOfferId = (string)$input->getArgument(self::ARG_INPOST_OFFER_ID);

        $output->writeln("<info>Refreshing offer from InPost API...</info>");
        $output->writeln("InPost Offer ID: {$inpostOfferId}");
        $output->writeln('');

        try {
            $offer = $this->offerUpdateService->refreshOfferFromApi($inpostOfferId);

            if (!$offer) {
                $output->writeln("<error>✗ Offer not found</error>");
                return Cli::RETURN_FAILURE;
            }

            $output->writeln("<info>✓ Offer refreshed successfully!</info>");
            $output->writeln('');
            $output->writeln("Entity ID: {$offer->getId()}");
            $output->writeln("Status: {$offer->getStatus()}");
            $output->writeln("Validation Status: {$offer->getData('inpost_validation_status')}");
            $output->writeln("Has Validation Errors: " . ($offer->hasValidationErrors() ? 'Yes' : 'No'));

            $validationData = $offer->getData('inpost_validation');
            if ($validationData) {
                $errors = json_decode($validationData, true);
                $errorCount = isset($errors['error_count']) ? $errors['error_count'] : count($errors);
                $output->writeln("Validation Error Count: {$errorCount}");
                $output->writeln('');
                $output->writeln("Validation Data:");
                $output->writeln(substr($validationData, 0, 500));
            }

            return Cli::RETURN_SUCCESS;

        } catch (\Exception $e) {
            $output->writeln("<error>✗ Error: {$e->getMessage()}</error>");
            if ($output->isVerbose()) {
                $output->writeln('');
                $output->writeln($e->getTraceAsString());
            }
            return Cli::RETURN_FAILURE;
        }
    }
}
