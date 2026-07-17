<?php
declare(strict_types=1);

namespace Inpost\VonHalsky\Block\Adminhtml\System\Config;

use Magento\Config\Block\System\Config\Form\Field;
use Magento\Framework\Data\Form\Element\AbstractElement;

/**
 * Refresh Organizations button block for admin system configuration
 */
class RefreshOrganizationsButton extends Field
{
    /**
     * @var string
     */
    protected $_template = 'Inpost_VonHalsky::system/config/refresh_organizations_button.phtml';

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
     * Get AJAX URL for refresh organizations endpoint
     *
     * @return string
     */
    public function getAjaxUrl(): string
    {
        return $this->getUrl('inpost_vonhalsky/system_config/refreshOrganizations');
    }

    /**
     * Get button HTML ID
     *
     * @return string
     */
    public function getButtonId(): string
    {
        return 'refresh_organizations_button';
    }

    /**
     * Get result container HTML ID
     *
     * @return string
     */
    public function getResultContainerId(): string
    {
        return 'refresh_organizations_result';
    }

    /**
     * Get button label
     *
     * @return string
     */
    public function getButtonLabel(): string
    {
        return (string)__('Refresh Organizations List');
    }

    /**
     * Get loading label
     *
     * @return string
     */
    public function getLoadingLabel(): string
    {
        return (string)__('Refreshing...');
    }

    /**
     * Get organization dropdown element ID
     *
     * @return string
     */
    public function getOrganizationDropdownId(): string
    {
        return 'inpost_vonhalsky_api_settings_organization_id';
    }
}
