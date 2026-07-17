<?php
declare(strict_types=1);

namespace Inpost\VonHalsky\Controller\Auth;

use Inpost\VonHalsky\Service\Auth\OAuth2Service;
use Magento\Framework\App\Action\Action;
use Magento\Framework\App\Action\Context;
use Magento\Framework\Controller\Result\Json;
use Magento\Framework\Controller\Result\JsonFactory;
use Magento\Framework\Session\SessionManagerInterface;
use Psr\Log\LoggerInterface;

class GetUrl extends Action
{
    public function __construct(
        Context $context,
        private readonly JsonFactory $resultJsonFactory,
        private readonly OAuth2Service $oauth2Service,
        private readonly SessionManagerInterface $session,
        private readonly LoggerInterface $logger
    ) {
        parent::__construct($context);
    }

    /**
     * Get authorization URL with PKCE parameters
     *
     * @return Json
     */
    public function execute(): Json
    {
        $result = $this->resultJsonFactory->create();

        try {
            // Get authorization URL with PKCE
            $authData = $this->oauth2Service->getAuthorizationUrl();

            $result->setData([
                'success' => true,
                'auth_url' => $authData['url'],
                'state' => $authData['state']
            ]);

        } catch (\Exception $e) {
            $this->logger->error('Failed to generate authorization URL', [
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString()
            ]);

            $result->setData([
                'success' => false,
                'error' => $e->getMessage()
            ]);
        }

        return $result;
    }
}
