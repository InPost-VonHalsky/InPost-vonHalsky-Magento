<?php
declare(strict_types=1);

namespace Inpost\VonHalsky\Console\Command;

use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Magento\Framework\Console\Cli;
use Inpost\VonHalsky\Cron\SyncOrders as SyncOrdersCron;

class RunSyncOrders extends Command
{
    /**
     * Command name
     */
    const COMMAND_NAME = 'inpost:run-sync-orders-cron';

    /**
     * @param SyncOrdersCron $syncOrdersCron
     * @param string|null $name
     */
    public function __construct(
        private readonly SyncOrdersCron $syncOrdersCron,
        string $name = null
    ) {
        parent::__construct($name);
    }

    /**
     * Configure command
     */
    protected function configure(): void
    {
        $this->setName(self::COMMAND_NAME)
            ->setDescription('Run InPost Orders Sync cron job manually')
            ->addOption(
                'force',
                'f',
                InputOption::VALUE_NONE,
                'Force execution even if already running'
            );

        parent::configure();
    }

    /**
     * Execute command
     *
     * @param InputInterface $input
     * @param OutputInterface $output
     * @return int
     */
    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $output->writeln('<info>Starting InPost Orders Sync cron job manually...</info>');

        try {
            $force = $input->getOption('force');
            
            if ($force) {
                $output->writeln('<comment>Force mode enabled - running regardless of lock status</comment>');
            }

            // Execute the cron job
            $this->syncOrdersCron->execute();

            $output->writeln('<info>InPost Orders Sync cron job completed successfully!</info>');
            $output->writeln('<comment>Check var/log/system.log for detailed execution logs</comment>');
            
            return Cli::RETURN_SUCCESS;

        } catch (\Exception $e) {
            $output->writeln(sprintf(
                '<error>Error running InPost Orders Sync cron job: %s</error>',
                $e->getMessage()
            ));

            $output->writeln('<comment>Check var/log/system.log for detailed error information</comment>');
            
            return Cli::RETURN_FAILURE;
        }
    }
}
