<?php
declare(strict_types=1);

namespace Inpost\VonHalsky\Block\Adminhtml\System\Config;

use Magento\Backend\Block\Template\Context;
use Magento\Config\Block\System\Config\Form\Field;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\Data\Form\Element\AbstractElement;
use Magento\Store\Model\ScopeInterface;

/**
 * OAuth Connect button block for admin system configuration
 */
class ConnectButton extends Field
{
    /**
     * @var string
     */
    protected $_template = 'Inpost_VonHalsky::system/config/connect_button.phtml';

    /**
     * @var ScopeConfigInterface
     */
    private readonly ScopeConfigInterface $scopeConfig;

    /**
     * @param Context $context
     * @param array $data
     */
    public function __construct(
        Context $context,
        array $data = []
    ) {
        parent::__construct($context, $data);
        $this->scopeConfig = $context->getScopeConfig();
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
     * Get AJAX URL for auth URL endpoint
     *
     * @return string
     */
    public function getAuthUrlEndpoint(): string
    {
        return $this->getUrl('inpost_vonhalsky/system_config/getAuthUrl');
    }

    /**
     * Get button HTML ID
     *
     * @return string
     */
    public function getButtonId(): string
    {
        return 'inpost_oauth_connect_button';
    }

    /**
     * Get result container HTML ID
     *
     * @return string
     */
    public function getResultContainerId(): string
    {
        return 'inpost_oauth_connect_result';
    }

    /**
     * Get button label
     *
     * @return string
     */
    public function getButtonLabel(): string
    {
        return (string)__('Connect to InPost');
    }

    /**
     * Get loading label
     *
     * @return string
     */
    public function getLoadingLabel(): string
    {
        return (string)__('Connecting...');
    }

    /**
     * Get expected OAuth origin for postMessage validation
     * This is critical for security to prevent fake OAuth messages
     *
     * @return string
     */
    public function getExpectedAuthOrigin(): string
    {
        // Get from configuration or use default InPost domain
        $authOrigin = $this->scopeConfig->getValue(
            'inpost_vonhalsky/api_settings/auth_origin',
            ScopeInterface::SCOPE_STORE
        );

        // Fallback to authorization service URL if auth_origin is not configured
        if (empty($authOrigin)) {
            $authOrigin = $this->scopeConfig->getValue(
                'inpost_vonhalsky/api_settings/authorization_service_url',
                ScopeInterface::SCOPE_STORE
            );
        }

        // Parse and return only the origin (protocol + host)
        if (!empty($authOrigin)) {
            $parts = parse_url((string) $authOrigin);
            if (isset($parts['scheme']) && isset($parts['host'])) {
                return $parts['scheme'] . '://' . $parts['host'];
            }
        }

        // Final fallback to stage environment
        return 'https://stage-account.inpost-group.com';
    }

    /**
     * Whether to reload page on successful connection
     *
     * @return bool
     */
    public function shouldReloadOnSuccess(): bool
    {
        return true;
    }
}
