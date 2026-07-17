<?php
declare(strict_types=1);

namespace Inpost\VonHalsky\Controller\Adminhtml\Product;

use Magento\Backend\App\Action;
use Magento\Backend\App\Action\Context;
use Magento\Backend\Model\Session;
use Magento\Catalog\Model\ResourceModel\Product\CollectionFactory as ProductCollectionFactory;
use Magento\Framework\App\Action\HttpPostActionInterface;
use Magento\Framework\Controller\ResultFactory;
use Magento\Ui\Component\MassAction\Filter;

/**
 * Entry point for the "Wystaw na VonHalsky" mass action on the catalog product grid.
 *
 * Resolves the selected product IDs via Magento's Filter component,
 * persists them in the backend session, and redirects to the confirmation page.
 */
class MassListOnInpost extends Action implements HttpPostActionInterface
{
    public const ADMIN_RESOURCE = 'Inpost_VonHalsky::create_draft';

    public const SESSION_KEY_PRODUCT_IDS = 'inpost_mass_list_product_ids';

    public function __construct(
        Context $context,
        private readonly Filter $filter,
        private readonly ProductCollectionFactory $productCollectionFactory,
        private readonly Session $backendSession
    ) {
        parent::__construct($context);
    }

    public function execute()
    {
        try {
            $collection = $this->filter->getCollection($this->productCollectionFactory->create());
            $productIds = $collection->getAllIds();

            if (empty($productIds)) {
                $this->messageManager->addWarningMessage(__('No products selected.'));
                return $this->resultFactory->create(ResultFactory::TYPE_REDIRECT)
                    ->setPath('catalog/product/index');
            }

            $this->backendSession->setData(self::SESSION_KEY_PRODUCT_IDS, $productIds);

            return $this->resultFactory->create(ResultFactory::TYPE_REDIRECT)
                ->setPath('inpost_vonhalsky/product/massListConfirm');
        } catch (\Exception $e) {
            $this->messageManager->addErrorMessage(
                __('An error occurred while processing the selected products.')
            );
            return $this->resultFactory->create(ResultFactory::TYPE_REDIRECT)
                ->setPath('catalog/product/index');
        }
    }
}
