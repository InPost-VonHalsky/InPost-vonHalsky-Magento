<?php
declare(strict_types=1);

namespace Inpost\VonHalsky\Console\Command;

use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Output\OutputInterface;
use Inpost\VonHalsky\Service\Sync\AttributeSyncService;
use Inpost\VonHalsky\Model\ResourceModel\CategoryMapping\CollectionFactory as CategoryMappingCollectionFactory;
use Psr\Log\LoggerInterface;

class SyncAttributesCommand extends Command
{
    private const COMMAND_NAME = 'inpost:attributes:sync';

    public function __construct(
        private readonly AttributeSyncService $attributeSyncService,
        private readonly CategoryMappingCollectionFactory $categoryMappingCollectionFactory,
        private readonly LoggerInterface $logger
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->setName(self::COMMAND_NAME)
            ->setDescription('Sync attributes from VonHalsky API using normalized structure')
            ->addArgument(
                'category_id',
                InputArgument::OPTIONAL,
                'Specific InPost category ID to sync (optional)'
            )
            ->addOption(
                'language',
                'l',
                InputOption::VALUE_OPTIONAL,
                'Language code (default: all languages)',
                null
            )
            ->addOption(
                'debug',
                null,
                InputOption::VALUE_NONE,
                'Enable debug logging for troubleshooting'
            );
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $categoryId = $input->getArgument('category_id');
        $language = $input->getOption('language');
        $debug = $input->getOption('debug');

        $output->writeln('<info>Starting attribute sync using normalized structure</info>');

        if ($debug) {
            $output->writeln('<comment>DEBUG MODE - Detailed logging enabled</comment>');
        }

        try {
            $categoryMappingCollection = $this->categoryMappingCollectionFactory->create();

            // Filter by specific category if provided
            if ($categoryId) {
                $categoryMappingCollection->addFieldToFilter('category_mapping_id', $categoryId);
                $output->writeln(sprintf('<info>Syncing attributes for category: %s</info>', $categoryId));
            }

            // Filter by language if provided
            if ($language) {
                $categoryMappingCollection->addFieldToFilter('language', $language);
                $output->writeln(sprintf('<info>Syncing attributes for language: %s</info>', $language));
            }

            $totalCategories = $categoryMappingCollection->getSize();
            if ($totalCategories === 0) {
                $output->writeln('<comment>No categories found matching the criteria</comment>');
                return Command::SUCCESS;
            }

            $output->writeln(sprintf('<info>Found %d categories to process</info>', $totalCategories));

            $totalProcessed = 0;
            $totalErrors = 0;
            $categoriesProcessed = 0;
            $skippedNonLeaf = 0;

            foreach ($categoryMappingCollection as $categoryMapping) {
                $categoriesProcessed++;
                $categoryName = $categoryMapping->getData('name');
                $categoryInpostId = $categoryMapping->getData('category_mapping_id');
                $categoryLanguage = $categoryMapping->getData('language');
                $isLeaf = (bool)$categoryMapping->getData('is_leaf');

                // Skip non-leaf categories (parent categories don't have product attributes)
                if (!$isLeaf) {
                    $skippedNonLeaf++;
                    if ($debug) {
                        $output->writeln(sprintf(
                            "\r\033[2K<comment>Skipping non-leaf category %d/%d: %s (parent category)</comment>",
                            $categoriesProcessed,
                            $totalCategories,
                            $categoryName
                        ));
                    }
                    continue;
                }

                $output->write(sprintf(
                    "\r\033[2K<info>Processing category %d/%d: %s (%s, %s)...</info>",
                    $categoriesProcessed,
                    $totalCategories,
                    $categoryName,
                    $categoryInpostId,
                    $categoryLanguage
                ));

                try {
                    $processed = $this->attributeSyncService->syncCategoryAttributes($categoryMapping, $debug);
                    $totalProcessed += $processed;

                    if ($debug) {
                        $output->writeln('');
                        $output->writeln(sprintf(
                            '<info>  Processed %d attributes for category %s</info>',
                            $processed,
                            $categoryName
                        ));
                    }

                } catch (\Exception $e) {
                    $totalErrors++;
                    $output->writeln('');
                    $output->writeln(sprintf(
                        '<error>  Failed to sync attributes for category %s: %s</error>',
                        $categoryName,
                        $e->getMessage()
                    ));

                    $this->logger->error('Attribute sync failed for category', [
                        'category_id' => $categoryInpostId,
                        'category_name' => $categoryName,
                        'error' => $e->getMessage(),
                        'trace' => $e->getTraceAsString()
                    ]);
                }
            }

            // Move to a new line after the live progress output
            $output->writeln('');

            $output->writeln(sprintf(
                '<info>Sync completed. Categories: %d, Skipped (non-leaf): %d, Attributes processed: %d, Errors: %d</info>',
                $categoriesProcessed,
                $skippedNonLeaf,
                $totalProcessed,
                $totalErrors
            ));

            if ($totalErrors > 0) {
                $output->writeln('<comment>Some categories had errors. Check logs for details.</comment>');
                return Command::FAILURE;
            }

            return Command::SUCCESS;

        } catch (\Exception $e) {
            $output->writeln(sprintf('<error>Sync failed: %s</error>', $e->getMessage()));
            $this->logger->error('Attribute sync command failed: ' . $e->getMessage(), [
                'trace' => $e->getTraceAsString()
            ]);
            return Command::FAILURE;
        }
    }
}