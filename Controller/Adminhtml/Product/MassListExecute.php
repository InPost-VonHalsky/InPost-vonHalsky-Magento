<?php
declare(strict_types=1);

namespace Inpost\VonHalsky\Controller\Adminhtml\Product;

use Inpost\VonHalsky\Service\Offer\OfferCreationService;
use Inpost\VonHalsky\Service\Offer\ProductPreValidationService;
use Magento\Backend\App\Action;
use Magento\Backend\App\Action\Context;
use Magento\Backend\Model\Session;
use Magento\Framework\App\Action\HttpPostActionInterface;
use Magento\Framework\Controller\ResultFactory;
use Psr\Log\LoggerInterface;

/**
 * Processes the confirmed bulk-listing form submission.
 *
 * Reads product IDs from session, re-validates server-side, and creates
 * DRAFT offers for all non-blocked products via OfferCreationService.
 */
class MassListExecute extends Action implements HttpPostActionInterface
{
    public const ADMIN_RESOURCE = 'Inpost_VonHalsky::create_draft';

    public function __construct(
        Context $context,
        private readonly OfferCreationService $offerCreationService,
        private readonly ProductPreValidationService $preValidationService,
        private readonly Session $backendSession,
        private readonly LoggerInterface $logger
    ) {
        parent::__construct($context);
    }

    public function execute()
    {
        // Read and immediately clear session data to prevent double-submit
        $productIds = (array) $this->backendSession->getData(MassListOnInpost::SESSION_KEY_PRODUCT_IDS);
        $this->backendSession->unsetData(MassListOnInpost::SESSION_KEY_PRODUCT_IDS);
        $this->backendSession->unsetData(MassListConfirm::SESSION_KEY_VALIDATION);

        if (empty($productIds)) {
            $this->messageManager->addWarningMessage(
                __('Session expired or no products were selected. Please start over.')
            );
            return $this->resultFactory->create(ResultFactory::TYPE_REDIRECT)
                ->setPath('catalog/product/index');
        }

        // Parse and validate store_organization from POST
        $storeOrg = trim((string) $this->getRequest()->getParam('store_organization', ''));
        [$storeId, $organizationId] = $this->parseStoreOrganization($storeOrg);

        if (!$storeId || !$organizationId) {
            $this->messageManager->addErrorMessage(
                __('Invalid store/organization selection. Please go back and select a valid option.')
            );
            return $this->resultFactory->create(ResultFactory::TYPE_REDIRECT)
                ->setPath('catalog/product/index');
        }

        $createdCount = 0;
        $skippedCount = 0;
        $errorCount   = 0;

        foreach ($productIds as $productId) {
            $productId = (int) $productId;

            // Server-side re-validation
            $validation = $this->preValidationService->validate($productId);

            if ($validation['status'] === ProductPreValidationService::STATUS_BLOCKED) {
                $skippedCount++;
                continue;
            }

            try {
                $this->offerCreationService->createDraftOffer($productId, $storeId, $organizationId);
                $createdCount++;
            } catch (\RuntimeException $e) {
                // No category mapping — treat as skip
                $skippedCount++;
                $this->logger->info('[MassListExecute] Product skipped (no category mapping)', [
                    'product_id' => $productId,
                    'reason' => $e->getMessage(),
                ]);
            } catch (\Exception $e) {
                $errorCount++;
                $this->logger->error('[MassListExecute] Unexpected error creating draft offer', [
                    'product_id' => $productId,
                    'exception_class' => $e::class,
                    'exception_message' => $e->getMessage(),
                    'stack_trace' => $e->getTraceAsString(),
                ]);
            }
        }

        // Summary messages
        if ($createdCount > 0) {
            $offersGridUrl = $this->getUrl('inpost_vonhalsky/offer/index');
            $this->messageManager->addSuccessMessage(__(
                'A total of %1 draft offer(s) were created. <a href="%2">View offers</a>',
                $createdCount,
                $offersGridUrl
            ));
        }

        if ($skippedCount > 0) {
            $this->messageManager->addNoticeMessage(__(
                'A total of %1 product(s) were skipped (no InPost category mapping configured).',
                $skippedCount
            ));
        }

        if ($errorCount > 0) {
            $this->messageManager->addErrorMessage(__(
                '%1 product(s) failed due to unexpected errors. Please check the application log for details.',
                $errorCount
            ));
        }

        if ($createdCount > 0) {
            return $this->resultFactory->create(ResultFactory::TYPE_REDIRECT)
                ->setPath('inpost_vonhalsky/offer/index');
        }

        return $this->resultFactory->create(ResultFactory::TYPE_REDIRECT)
            ->setPath('catalog/product/index');
    }

    /**
     * Parse "store_id|organization_id" string.
     *
     * @return array{0: int|null, 1: string|null}
     */
    private function parseStoreOrganization(string $value): array
    {
        if (!str_contains($value, '|')) {
            return [null, null];
        }

        $parts = explode('|', $value, 2);
        if (count($parts) !== 2) {
            return [null, null];
        }

        $storeId = (int) trim($parts[0]);
        $orgId   = trim($parts[1]);

        if ($storeId <= 0 || $orgId === '' || $orgId === '0') {
            return [null, null];
        }

        return [$storeId, $orgId];
    }
}
