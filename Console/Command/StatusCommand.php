<?php
declare(strict_types=1);

namespace Inpost\VonHalsky\Console\Command;

use Inpost\VonHalsky\Helper\Config;
use Inpost\VonHalsky\Service\Auth\OAuth2Service;
use Magento\Catalog\Api\ProductRepositoryInterface;
use Psr\Log\LoggerInterface;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

class StatusCommand extends Command
{
    private const COMMAND_NAME = 'inpost:status';

    public function __construct(
        private readonly Config $configHelper,
        private readonly OAuth2Service $oAuth2Service,
        private readonly ProductRepositoryInterface $productRepository,
        private readonly LoggerInterface $logger
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->setName(self::COMMAND_NAME)
            ->setDescription('Check VonHalsky configuration and status');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $output->writeln('<info>VonHalsky Status Check</info>');
        $output->writeln('<info>=====================================</info>');

        // Check configuration
        $output->writeln('<comment>Configuration:</comment>');
        $organizationId = $this->configHelper->getOrganizationId();
        $clientId = $this->configHelper->getClientId();
        
        $output->writeln("  Organization ID: " . ($organizationId ? '<info>✓ Set</info>' : '<error>✗ Not set</error>'));
        $output->writeln("  Client ID: " . ($clientId ? '<info>✓ Set</info>' : '<error>✗ Not set</error>'));

        // Check authentication
        $output->writeln('<comment>Authentication:</comment>');
        try {
            $tokenInfo = $this->oAuth2Service->showValidAccessToken();
            if ($tokenInfo['success']) {
                $output->writeln("  Access Token: <info>✓ Valid</info>");
                $output->writeln("    Preview: {$tokenInfo['token_preview']}");
            } else {
                $output->writeln("  Access Token: <error>✗ Invalid</error>");
            }
        } catch (\Exception $e) {
            $output->writeln("  Access Token: <error>✗ Error: {$e->getMessage()}</error>");
        }

        // Check InPost virtual product
        $output->writeln('<comment>Products:</comment>');
        try {
            $product = $this->productRepository->get('inpost-virtual-item');
            $output->writeln("  InPost Virtual Product: <info>✓ Exists ({$product->getName()})</info>");
        } catch (\Magento\Framework\Exception\NoSuchEntityException) {
            $output->writeln("  InPost Virtual Product: <error>✗ Not found</error>");
            $output->writeln("    Run: <comment>bin/magento inpost:create-product</comment>");
        }

        $output->writeln('');
        
        // Check if ready for sync
        $isReady = $organizationId && $clientId;
        if ($isReady) {
            $output->writeln('<info>✓ Ready for synchronization!</info>');
            $output->writeln('  You can now run: <comment>bin/magento inpost:orders:sync</comment>');
        } else {
            $output->writeln('<error>✗ Configuration incomplete</error>');
            $output->writeln('  Please configure Organization ID and Client ID in Admin Panel');
        }

        return Command::SUCCESS;
    }
}
