<?php
declare(strict_types=1);

namespace Inpost\VonHalsky\Block\Adminhtml\CategoryMapping;

use Inpost\VonHalsky\Api\Data\CategoryMappingInterface;
use Magento\Backend\Block\Template;
use Magento\Backend\Block\Template\Context;
use Magento\Framework\Data\FormFactory;
use Magento\Framework\Registry;

/**
 * Category mapping form block
 */
class Form extends Template
{
    /**
     * @var string
     */
    protected $_template = 'Inpost_VonHalsky::categorymapping/form.phtml';

    /**
     * @var CategoryMappingInterface|null
     */
    private $categoryMapping;

    /**
     * @param Context $context
     * @param FormFactory $formFactory
     * @param Registry $registry
     * @param array $data
     */
    public function __construct(
        Context $context,
        private readonly FormFactory $formFactory,
        private readonly Registry $registry,
        array $data = []
    ) {
        parent::__construct($context, $data);
    }

    /**
     * Get category mapping
     *
     * @return CategoryMappingInterface|null
     */
    public function getCategoryMapping(): ?CategoryMappingInterface
    {
        if ($this->categoryMapping === null) {
            $this->categoryMapping = $this->getData('category_mapping');
        }
        return $this->categoryMapping;
    }

    /**
     * Check if this is a new category
     *
     * @return bool
     */
    public function isNew(): bool
    {
        $categoryMapping = $this->getCategoryMapping();
        return !$categoryMapping || !$categoryMapping->getEntityId();
    }

    /**
     * Get form action URL
     *
     * @return string
     */
    public function getFormActionUrl(): string
    {
        $categoryMapping = $this->getCategoryMapping();
        if ($categoryMapping && $categoryMapping->getEntityId()) {
            return $this->getUrl('*/*/save', ['id' => $categoryMapping->getEntityId()]);
        }
        return $this->getUrl('*/*/save');
    }

    /**
     * Get back URL
     *
     * @return string
     */
    public function getBackUrl(): string
    {
        return $this->getUrl('*/*/index');
    }

    /**
     * Get delete URL
     *
     * @return string
     */
    public function getDeleteUrl(): string
    {
        $categoryMapping = $this->getCategoryMapping();
        if ($categoryMapping && $categoryMapping->getEntityId()) {
            return $this->getUrl('*/*/delete', ['id' => $categoryMapping->getEntityId()]);
        }
        return '';
    }

    /**
     * Get form key
     *
     * @return string
     */
    public function getFormKey(): string
    {
        return $this->formKey->getFormKey();
    }
}
