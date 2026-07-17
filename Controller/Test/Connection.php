<?php
declare(strict_types=1);

namespace Inpost\VonHalsky\Controller\Test;

use Inpost\VonHalsky\Service\Auth\OAuth2Service;
use Magento\Framework\App\Action\Action;
use Magento\Framework\App\Action\Context;
use Magento\Framework\Controller\Result\Json;
use Magento\Framework\Controller\Result\JsonFactory;
use Psr\Log\LoggerInterface;

class Connection extends Action
{
    public function __construct(
        Context $context,
        private readonly JsonFactory $resultJsonFactory,
        private readonly OAuth2Service $oauth2Service,
        private readonly LoggerInterface $logger
    ) {
        parent::__construct($context);
    }

    /**
     * Test InPost connection
     *
     * @return Json
     */
    public function execute(): Json
    {
        $result = $this->resultJsonFactory->create();

        try {
            // Check if we have valid access token
            $accessToken = $this->oauth2Service->getValidAccessToken();
            if ($accessToken) {
                $this->logger->info('InPost connection test successful', [
                    'token_preview' => substr($accessToken, 0, 20) . '...'
                ]);

                $result->setData([
                    'success' => true,
                    'message' => 'Connection to VonHalsky is active',
                    'token_preview' => substr($accessToken, 0, 20) . '...',
                    'is_connected' => true
                ]);
            } else {
                $result->setData([
                    'success' => false,
                    'message' => 'No valid InPost connection found. Please connect using the Connect button.',
                    'is_connected' => false
                ]);
            }

        } catch (\Exception $e) {
            $this->logger->error('InPost connection test failed', [
                'error' => $e->getMessage()
            ]);

            $result->setData([
                'success' => false,
                'message' => 'Connection test failed: ' . $e->getMessage(),
                'error' => $e->getMessage(),
                'is_connected' => false
            ]);
        }

        return $result;
    }
}
