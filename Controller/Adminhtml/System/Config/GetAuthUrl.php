<?php
declare(strict_types=1);

namespace Inpost\VonHalsky\Controller\Adminhtml\System\Config;

use Inpost\VonHalsky\Service\Auth\OAuth2Service;
use Magento\Backend\App\Action;
use Magento\Backend\App\Action\Context;
use Magento\Framework\Controller\Result\Json;
use Magento\Framework\Controller\Result\JsonFactory;
use Psr\Log\LoggerInterface;

class GetAuthUrl extends Action
{
    /**
     * Authorization level of a basic admin session
     */
    public const ADMIN_RESOURCE = 'Inpost_VonHalsky::config';

    public function __construct(
        Context $context,
        private readonly JsonFactory $resultJsonFactory,
        private readonly OAuth2Service $oauth2Service,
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
            // Get scope information from the request (from system config context)
            $store = $this->getRequest()->getParam('store');
            $website = $this->getRequest()->getParam('website');

            // Determine scope and scope_id
            $scope = 'default';
            $scopeId = 0;

            if ($store) {
                $scope = 'store';
                $scopeId = (int)$store;
            } elseif ($website) {
                $scope = 'website';
                $scopeId = (int)$website;
            }

            $this->logger->info('Initiating OAuth connection from admin scope', [
                'scope' => $scope,
                'scope_id' => $scopeId,
                'store_param' => $store,
                'website_param' => $website
            ]);

            // Get authorization URL with PKCE
            $authData = $this->oauth2Service->getAuthorizationUrl();

            $this->logger->info('Generated authorization URL', [
                'state' => $authData['state']
            ]);

            // Note: PKCE parameters are now stored in cache by OAuth2Service
            // This allows them to persist across admin/frontend session boundaries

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
