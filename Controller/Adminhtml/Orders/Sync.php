<?php
declare(strict_types=1);

namespace Inpost\VonHalsky\Controller\Adminhtml\Orders;

use Magento\Backend\App\Action;
use Magento\Backend\App\Action\Context;
use Magento\Framework\Controller\Result\Redirect;
use Inpost\VonHalsky\Service\Sync\OrderSyncService;
use Inpost\VonHalsky\Helper\Config;
use Psr\Log\LoggerInterface;

class Sync extends Action
{
    /**
     * @param Context $context
     * @param OrderSyncService $orderSyncService
     * @param Config $config
     * @param LoggerInterface $logger
     */
    public function __construct(
        Context $context,
        private readonly OrderSyncService $orderSyncService,
        private readonly Config $config,
        private readonly LoggerInterface $logger
    ) {
        parent::__construct($context);
    }

    /**
     * Execute action
     *
     * @return Redirect
     */
    public function execute(): Redirect
    {
        $resultRedirect = $this->resultRedirectFactory->create();
        $resultRedirect->setPath('inpost_vonhalsky/orders/index');

        // Get parameters from request or use defaults
        $language = $this->getRequest()->getParam('language', 'pl');
        $orderStatus = $this->getRequest()->getParam('status', null);
        $configLimit = $this->config->getSyncOrdersLimit();
        $limit = (int) $this->getRequest()->getParam('limit', $configLimit); // Use config limit as default
        $offset = (int) $this->getRequest()->getParam('offset', 0);

        try {
            $this->logger->info('Starting orders sync from admin panel', [
                'language' => $language,
                'status' => $orderStatus,
                'limit' => $limit,
                'config_limit' => $configLimit,
                'offset' => $offset
            ]);

            $this->messageManager->addNoticeMessage(
                __('Starting orders sync with limit %1... This may take a few moments.', $limit)
            );

            // Use the same sync service as the console command
            $result = $this->orderSyncService->syncOrdersForLanguage(
                $language,
                $orderStatus,
                $limit,
                $offset,
                false // Not a dry run
            );

            $newOrders = $result['saved'];
            $updatedOrders = $result['updated'] ?? 0;
            $totalProcessed = $newOrders + $updatedOrders;

            if ($result['errors'] > 0) {
                // Show success but with warnings
                if ($newOrders > 0 || $updatedOrders > 0) {
                    $this->messageManager->addWarningMessage(
                        __(
                            'Orders sync completed with warnings. New: %1, Updated: %2, Errors: %3. Check logs for details.',
                            $newOrders,
                            $updatedOrders,
                            $result['errors']
                        )
                    );
                } else {
                    $this->messageManager->addErrorMessage(
                        __(
                            'Orders sync failed with %1 errors. No orders were processed. Check logs for details.',
                            $result['errors']
                        )
                    );
                }

                $this->logger->warning('Orders sync completed with errors', [
                    'new_orders' => $newOrders,
                    'updated_orders' => $updatedOrders,
                    'errors' => $result['errors'],
                    'error_details' => $result['error_details'] ?? []
                ]);
            } else {
                // Pure success
                if ($newOrders > 0 && $updatedOrders > 0) {
                    $this->messageManager->addSuccessMessage(
                        __(
                            'Orders sync completed successfully! Created %1 new orders and updated %2 existing orders.',
                            $newOrders,
                            $updatedOrders
                        )
                    );
                } elseif ($newOrders > 0) {
                    $this->messageManager->addSuccessMessage(
                        __('Orders sync completed successfully! Created %1 new orders.', $newOrders)
                    );
                } elseif ($updatedOrders > 0) {
                    $this->messageManager->addSuccessMessage(
                        __('Orders sync completed successfully! Updated %1 existing orders.', $updatedOrders)
                    );
                } else {
                    $this->messageManager->addNoticeMessage(
                        __('Orders sync completed. No new orders found to process.')
                    );
                }

                $this->logger->info('Orders sync completed successfully', [
                    'new_orders' => $newOrders,
                    'updated_orders' => $updatedOrders,
                    'errors' => $result['errors']
                ]);
            }

        } catch (\Exception $e) {
            $this->messageManager->addErrorMessage(
                __('Orders sync failed: %1', $e->getMessage())
            );
            
            $this->logger->error('Orders sync failed in admin panel', [
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString()
            ]);
        }

        return $resultRedirect;
    }

    /**
     * Check if admin user has access to this action
     *
     * @return bool
     */
    protected function _isAllowed(): bool
    {
        return $this->_authorization->isAllowed('Inpost_VonHalsky::orders');
    }
}
