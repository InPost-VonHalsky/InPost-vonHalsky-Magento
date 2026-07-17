<?php
declare(strict_types=1);

namespace Inpost\VonHalsky\Console\Command;

use Inpost\VonHalsky\Service\Api\CategoriesService;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

class TestCategoryDepthCommand extends Command
{
    public function __construct(
        private readonly CategoriesService $categoriesService
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->setName('inpost:test:category-depth')
            ->setDescription('Test fetching InPost category at different depth levels to verify API responses')
            ->addArgument('category_id', InputArgument::REQUIRED, 'InPost Category UUID')
            ->addOption('language', 'l', InputOption::VALUE_OPTIONAL, 'Language code', 'pl')
            ->addOption('max-depth', 'd', InputOption::VALUE_OPTIONAL, 'Maximum depth to test (0-3)', '3');

        parent::configure();
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $categoryId = $input->getArgument('category_id');
        $language = $input->getOption('language');
        $maxDepth = min((int)$input->getOption('max-depth'), 3);

        $output->writeln(sprintf(
            '<info>Testing category %s with language %s at depth levels 0-%d</info>',
            $categoryId,
            $language,
            $maxDepth
        ));
        $output->writeln('');

        for ($depth = 0; $depth <= $maxDepth; $depth++) {
            $output->writeln(sprintf('<comment>=== Testing depth=%d ===</comment>', $depth));

            try {
                // Fetch category from API with specific depth
                $apiResponse = $this->categoriesService->getCategory($categoryId, $language, $depth);

                if (!($apiResponse['success'] ?? false)) {
                    $output->writeln('<error>API call failed</error>');
                    $output->writeln(sprintf('Response: %s', json_encode($apiResponse, JSON_PRETTY_PRINT)));
                    continue;
                }

                $categoryData = $apiResponse['data'] ?? null;
                if (!$categoryData) {
                    $output->writeln('<error>No category data in response</error>');
                    continue;
                }

                // Convert object to array for easier processing
                if (is_object($categoryData)) {
                    $categoryData = json_decode(json_encode($categoryData), true);
                }

                // Display category info
                $childrenCount = count($categoryData['children'] ?? []);
                $isLeaf = $categoryData['leaf'] ?? true;

                $output->writeln(sprintf(
                    'Category: <info>%s</info> (is_leaf=%s)',
                    $categoryData['name'] ?? 'Unknown',
                    $isLeaf ? '<fg=green>true</>' : '<fg=yellow>false</>'
                ));
                $output->writeln(sprintf('Direct children: <info>%d</info>', $childrenCount));

                // Count total descendants recursively
                $totalDescendants = $this->countDescendants($categoryData);
                $output->writeln(sprintf('Total descendants: <info>%d</info>', $totalDescendants));

                if ($childrenCount > 0) {
                    $output->writeln('');
                    $output->writeln('<comment>Tree structure:</comment>');
                    $this->printTree($categoryData, 0, $output);
                }

                $output->writeln('');

            } catch (\Exception $e) {
                $output->writeln(sprintf('<error>Error: %s</error>', $e->getMessage()));
                $output->writeln('');
            }
        }

        $output->writeln('<info>Test completed</info>');

        return Command::SUCCESS;
    }

    /**
     * Count all descendants recursively
     */
    private function countDescendants(array $category): int
    {
        $count = count($category['children'] ?? []);

        foreach ($category['children'] ?? [] as $child) {
            $count += $this->countDescendants($child);
        }

        return $count;
    }

    /**
     * Print category tree structure
     */
    private function printTree(array $category, int $level, OutputInterface $output): void
    {
        $indent = str_repeat('  ', $level);
        $childrenCount = count($category['children'] ?? []);
        $isLeaf = $category['leaf'] ?? true;

        $output->writeln(sprintf(
            '%s- %s (ID: %s, leaf: %s, children: %d)',
            $indent,
            $category['name'] ?? 'Unknown',
            substr($category['id'] ?? '', 0, 8) . '...',
            $isLeaf ? 'yes' : 'no',
            $childrenCount
        ));

        foreach ($category['children'] ?? [] as $child) {
            $this->printTree($child, $level + 1, $output);
        }
    }
}
