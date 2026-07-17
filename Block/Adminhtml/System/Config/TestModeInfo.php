<?php
declare(strict_types=1);

namespace Inpost\VonHalsky\Block\Adminhtml\System\Config;

use Magento\Backend\Block\Template\Context;
use Magento\Config\Block\System\Config\Form\Field;
use Magento\Framework\Data\Form\Element\AbstractElement;
use Inpost\VonHalsky\Helper\Config;

/**
 * Test Mode Information display block for admin configuration
 */
class TestModeInfo extends Field
{
    public function __construct(
        Context $context,
        private readonly Config $configHelper,
        array $data = []
    ) {
        parent::__construct($context, $data);
    }

    /**
     * Render test mode information
     *
     * @param AbstractElement $element
     * @return string
     */
    protected function _getElementHtml(AbstractElement $element): string
    {
        $testModeEnabled = $this->configHelper->isTestModeEnabled();
        $apiUrl = $this->configHelper->getApiUrl();
        
        $html = '<div style="background: #f8f8f8; border: 1px solid #ddd; padding: 10px; border-radius: 4px;">';
        
        // Test mode status
        if ($testModeEnabled) {
            $html .= '<div style="color: #ff6600; font-weight: bold; margin-bottom: 8px;">';
            $html .= '🧪 TEST MODE ENABLED';
            $html .= '</div>';
            
            $html .= '<div style="margin-bottom: 8px;">';
            $html .= '<strong>Mock Bypass:</strong> Active<br>';
            $html .= '<strong>Header:</strong> X-Mock-Bypass: mock<br>';
            $html .= '<strong>Effect:</strong> API requests will be redirected to mock service';
            $html .= '</div>';
        } else {
            $html .= '<div style="color: #2eb85c; font-weight: bold; margin-bottom: 8px;">';
            $html .= '🔴 PRODUCTION MODE';
            $html .= '</div>';
            
            $html .= '<div style="margin-bottom: 8px;">';
            $html .= '<strong>Mock Bypass:</strong> Disabled<br>';
            $html .= '<strong>Header:</strong> Not added<br>';
            $html .= '<strong>Effect:</strong> API requests go to production endpoints';
            $html .= '</div>';
        }
        
        // API URL information
        $html .= '<div style="border-top: 1px solid #ddd; padding-top: 8px; margin-top: 8px;">';
        $html .= '<strong>Current API URL:</strong> ' . htmlspecialchars($apiUrl ?: 'Not configured');
        $html .= '</div>';
        
        // Documentation link
        $html .= '<div style="border-top: 1px solid #ddd; padding-top: 8px; margin-top: 8px; font-size: 12px; color: #666;">';
        $html .= '<strong>Documentation:</strong><br>';
        $html .= 'Test mode enables Mock Service Bypass. When enabled, all API requests include the X-Mock-Bypass header ';
        $html .= 'which redirects requests to the configured mock service while preserving the original path and query parameters.';
        $html .= '</div>';
        
        $html .= '</div>';
        
        return $html;
    }
}
