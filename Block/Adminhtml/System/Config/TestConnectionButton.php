<?php
declare(strict_types=1);

namespace Inpost\VonHalsky\Block\Adminhtml\System\Config;

use Magento\Backend\Block\Template\Context;
use Magento\Config\Block\System\Config\Form\Field;
use Magento\Framework\Data\Form\Element\AbstractElement;
use Magento\Store\Model\StoreManagerInterface;

/**
 * Test Connection button block for admin system configuration
 */
class TestConnectionButton extends Field
{
    /**
     * @var string
     */
    protected $_template = 'Inpost_VonHalsky::system/config/test_connection_button.phtml';

    /**
     * @param Context $context
     * @param StoreManagerInterface $storeManager
     * @param array $data
     */
    public function __construct(
        Context $context,
        private readonly StoreManagerInterface $storeManager,
        array $data = []
    ) {
        parent::__construct($context, $data);
    }

    /**
     * Remove scope label
     *
     * @param AbstractElement $element
     * @return string
     */
    public function render(AbstractElement $element): string
    {
        $element->unsScope()->unsCanUseWebsiteValue()->unsCanUseDefaultValue();
        return parent::render($element);
    }

    /**
     * Return element html
     *
     * @param AbstractElement $element
     * @return string
     */
    protected function _getElementHtml(AbstractElement $element): string
    {
        return $this->_toHtml();
    }

    /**
     * Get AJAX endpoint for test connection (frontend URL, not admin)
     *
     * @return string
     */
    public function getAjaxEndpoint(): string
    {
        try {
            // Get the default store's base URL (frontend, not admin)
            $store = $this->storeManager->getDefaultStoreView();
            if (!$store) {
                $store = $this->storeManager->getStore(0);
            }

            $baseUrl = $store->getBaseUrl(\Magento\Framework\UrlInterface::URL_TYPE_WEB);
            return rtrim((string) $baseUrl, '/') . '/inpost_vonhalsky/test/connection';
        } catch (\Exception) {
            // Fallback to relative URL
            return '/inpost_vonhalsky/test/connection';
        }
    }

    /**
     * Get button HTML ID
     *
     * @return string
     */
    public function getButtonId(): string
    {
        return 'inpost_test_connection_button';
    }

    /**
     * Get result container HTML ID
     *
     * @return string
     */
    public function getResultContainerId(): string
    {
        return 'inpost_test_connection_result';
    }

    /**
     * Get button label
     *
     * @return string
     */
    public function getButtonLabel(): string
    {
        return (string)__('Test Connection');
    }

    /**
     * Get loading label
     *
     * @return string
     */
    public function getLoadingLabel(): string
    {
        return (string)__('Testing...');
    }
}
