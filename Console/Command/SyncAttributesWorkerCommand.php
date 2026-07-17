<?php
declare(strict_types=1);

namespace Inpost\VonHalsky\Console\Command;

use Inpost\VonHalsky\Service\Sync\AttributeSyncService;
use Inpost\VonHalsky\Model\CategoryMappingFactory;
use Inpost\VonHalsky\Model\ResourceModel\CategoryMapping as CategoryMappingResource;
use Psr\Log\LoggerInterface;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * Worker command for parallel attribute sync - called by main sync command
 */
class SyncAttributesWorkerCommand extends Command
{
    private const COMMAND_NAME = 'inpost:attributes:sync-worker';

    public function __construct(
        private readonly AttributeSyncService $attributeSyncService,
        private readonly CategoryMappingFactory $categoryMappingFactory,
        private readonly CategoryMappingResource $categoryMappingResource,
        private readonly LoggerInterface $logger
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->setName(self::COMMAND_NAME)
            ->setDescription('Worker command for parallel attribute sync (internal use)')
            ->setHidden(true)
            ->addArgument(
                'category-ids',
                InputArgument::REQUIRED,
                'Comma-separated list of InPost category IDs to sync'
            )
            ->addOption(
                'language',
                'l',
                InputOption::VALUE_REQUIRED,
                'Language code',
                'pl'
            );
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $categoryIdsString = $input->getArgument('category-ids');
        $language = $input->getOption('language');
        
        $categoryIds = array_filter(array_map('trim', explode(',', $categoryIdsString)));
        
        if (empty($categoryIds)) {
            $output->writeln('<error>No category IDs provided</error>');
            return Command::FAILURE;
        }

        $synced = 0;
        $errors = 0;

        foreach ($categoryIds as $categoryId) {
            try {
                $categoryMapping = $this->categoryMappingFactory->create();
                $this->categoryMappingResource->loadByCategoryId($categoryMapping, $categoryId, $language);

                if (!$categoryMapping->getEntityId()) {
                    $errors++;
                    continue;
                }

                $this->attributeSyncService->syncCategoryAttributes($categoryMapping, false);
                $synced++;

            } catch (\Exception $e) {
                $errors++;
                $this->logger->error(sprintf(
                    'Worker failed for category %s: %s',
                    $categoryId,
                    $e->getMessage()
                ));
            }
        }

        // Output JSON result for parent process to parse
        $output->writeln(json_encode(['synced' => $synced, 'errors' => $errors]));

        return $errors > 0 ? Command::FAILURE : Command::SUCCESS;
    }
}
