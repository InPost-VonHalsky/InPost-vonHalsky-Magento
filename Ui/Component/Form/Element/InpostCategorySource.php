<?php
declare(strict_types=1);

namespace Inpost\VonHalsky\Ui\Component\Form\Element;

use Inpost\VonHalsky\Model\ResourceModel\CategoryMapping\CollectionFactory;
use Inpost\VonHalsky\Model\CategoryMapping;
use Inpost\VonHalsky\Model\OfferFactory;
use Magento\Framework\App\RequestInterface;
use Magento\Framework\Data\OptionSourceInterface;

/**
 * InPost Category Dropdown Options Provider
 *
 * Provides leaf categories with UUID values for offer form dropdown.
 * Only active leaf categories are included (categories that can be assigned to offers).
 * 
 * Performance optimization: On edit mode, only returns the selected category
 * instead of loading all categories from the database.
 */
class InpostCategorySource implements OptionSourceInterface
{
    public $defaultLanguage;
    public function __construct(
        private readonly CollectionFactory $collectionFactory,
        private readonly RequestInterface $request,
        private readonly OfferFactory $offerFactory
    ) {
    }

    /**
     * Get category options for dropdown
     *
     * Returns array of options with:
     * - value: inpost_category_id (UUID string)
     * - label: Category name with hierarchy prefix (e.g., "-- -- Electronics")
     * 
     * Performance optimization:
     * - On edit mode (id parameter present): returns only the selected category
     * - On new mode: returns all active leaf categories
     *
     * @return array Format: [['value' => 'uuid', 'label' => 'Category Name'], ...]
     */
    public function toOptionArray(): array
    {
        // Check if we're in edit mode
        $offerId = (int) $this->request->getParam('id');
        
        if ($offerId > 0) {
            // Edit mode: only return the selected category for performance
            return $this->getSelectedCategoryOption($offerId);
        }
        
        // New mode: return all active leaf categories
        return $this->getAllCategoryOptions();
    }
    
    /**
     * Get only the selected category option for edit mode
     * 
     * @param int $offerId
     * @return array
     */
    private function getSelectedCategoryOption(int $offerId): array
    {
        $offer = $this->offerFactory->create()->load($offerId);
        
        if (!$offer->getId()) {
            return [['value' => '', 'label' => __('-- Offer Not Found --')]];
        }
        
        $inpostCategoryId = $offer->getInpostCategoryId();
        
        if (!$inpostCategoryId) {
            return [['value' => '', 'label' => __('-- No Category Selected --')]];
        }
        
        // Load the specific category
        $collection = $this->collectionFactory->create();
        $collection->addFieldToSelect(['inpost_category_id', 'name', 'level'])
                   ->addFieldToFilter('inpost_category_id', $inpostCategoryId)
                   ->addFieldToFilter('language', $this->defaultLanguage)
                   ->setPageSize(1);
        
        $category = $collection->getFirstItem();
        
        if (!$category->getId()) {
            // Category not found - show UUID as fallback
            return [['value' => $inpostCategoryId, 'label' => __('Category: %1', $inpostCategoryId)]];
        }
        
        // Return single option with hierarchy prefix
        $prefix = str_repeat('-- ', (int)$category->getLevel());
        return [[
            'value' => $category->getInpostCategoryId(),
            'label' => $prefix . $category->getName()
        ]];
    }
    
    /**
     * Get all active leaf categories for new mode
     * 
     * @return array
     */
    private function getAllCategoryOptions(): array
    {
        $collection = $this->collectionFactory->create();
        $collection->addFieldToSelect(['inpost_category_id', 'name', 'level'])
                   ->addFieldToFilter('is_leaf', 1) // Only leaf categories
                   ->addFieldToFilter('is_active', 1) // Only active
                   ->addFieldToFilter('language', $this->defaultLanguage) // Default language
                   ->addOrder('level', 'ASC')
                   ->addOrder('name', 'ASC');

        $options = [
            ['value' => '', 'label' => __('-- Please Select Category --')]
        ];

        foreach ($collection as $category) {
            // Add visual hierarchy with dashes
            $prefix = str_repeat('-- ', (int)$category->getLevel());
            $options[] = [
                'value' => $category->getInpostCategoryId(), // UUID (not entity_id!)
                'label' => $prefix . $category->getName()
            ];
        }

        return $options;
    }
}
