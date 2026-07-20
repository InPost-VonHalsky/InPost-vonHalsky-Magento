<?php
declare(strict_types=1);

namespace Inpost\VonHalsky\Block\Adminhtml\System\Config;

use Magento\Backend\Block\Template\Context;
use Magento\Config\Block\System\Config\Form\Field;
use Magento\Framework\Data\Form\Element\AbstractElement;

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
     * @param array $data
     */
    public function __construct(
        Context $context,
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
     * Get AJAX endpoint for test connection (admin-only, ACL + admin URL secret key)
     *
     * @return string
     */
    public function getAjaxEndpoint(): string
    {
        return $this->getUrl('inpost_vonhalsky/system_config/testConnection');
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
