<?php
declare(strict_types=1);

namespace Inpost\VonHalsky\Cron;

use Inpost\VonHalsky\Helper\Config;
use Psr\Log\LoggerInterface;

/**
 * Base cron job class with common functionality
 */
abstract class AbstractCron
{
    /**
     * @param Config $config
     * @param LoggerInterface $logger
     */
    public function __construct(
        protected Config $config,
        protected LoggerInterface $logger
    ) {
    }

    /**
     * Execute cron job
     *
     * @return void
     */
    public function execute(): void
    {
        $jobName = $this->getJobName();
        
        if (!$this->isJobEnabled()) {
            $this->logger->info(sprintf('[InPost-Cron] %s is disabled, skipping execution', $jobName));
            return;
        }

        $limit = $this->getJobLimit();
        $this->logger->info(sprintf('[InPost-Cron] Starting %s with limit: %d', $jobName, $limit));

        try {
            $this->executeJob($limit);
            $this->logger->info(sprintf('[InPost-Cron] Completed %s successfully', $jobName));
        } catch (\Exception $e) {
            $this->logger->error(sprintf('[InPost-Cron] Error in %s: %s', $jobName, $e->getMessage()));
            throw $e;
        }
    }

    /**
     * Get job name for logging
     *
     * @return string
     */
    abstract protected function getJobName(): string;

    /**
     * Check if job is enabled
     *
     * @return bool
     */
    abstract protected function isJobEnabled(): bool;

    /**
     * Get job limit
     *
     * @return int
     */
    abstract protected function getJobLimit(): int;

    /**
     * Execute the actual job logic
     *
     * @param int $limit
     * @return void
     */
    abstract protected function executeJob(int $limit): void;
}
