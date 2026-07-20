<?php
declare(strict_types=1);

namespace Inpost\VonHalsky\Controller\Adminhtml\System\Config;

use Inpost\VonHalsky\Service\Auth\OAuth2Service;
use Magento\Backend\App\Action;
use Magento\Backend\App\Action\Context;
use Magento\Framework\Controller\Result\Json;
use Magento\Framework\Controller\Result\JsonFactory;
use Psr\Log\LoggerInterface;

/**
 * Admin-only endpoint that reports whether a valid InPost API connection exists.
 *
 * Runs in the adminhtml area (protected by the admin session, ACL and the
 * admin URL secret key). It intentionally returns only a boolean status and a
 * generic message — never a token preview or raw exception text.
 */
class TestConnection extends Action
{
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
     * @return Json
     */
    public function execute(): Json
    {
        $result = $this->resultJsonFactory->create();

        try {
            $isConnected = $this->oauth2Service->getValidAccessToken() !== null;

            return $result->setData([
                'success' => $isConnected,
                'is_connected' => $isConnected,
                'message' => $isConnected
                    ? (string) __('Connection to VonHalsky is active')
                    : (string) __('No valid InPost connection found. Please connect using the Connect button.'),
            ]);
        } catch (\Exception $e) {
            // Log server-side only; do not surface internal error details to the UI.
            $this->logger->error('InPost connection test failed', ['error' => $e->getMessage()]);

            return $result->setData([
                'success' => false,
                'is_connected' => false,
                'message' => (string) __('Connection test failed. Check the module logs for details.'),
            ]);
        }
    }
}
