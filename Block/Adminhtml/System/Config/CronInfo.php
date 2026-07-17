<?php
declare(strict_types=1);

namespace Inpost\VonHalsky\Block\Adminhtml\System\Config;

use Magento\Backend\Block\Template\Context;
use Magento\Config\Block\System\Config\Form\Field;
use Magento\Framework\Data\Form\Element\AbstractElement;

/**
 * Cron Information display block for admin configuration
 */
class CronInfo extends Field
{
    /**
     * Render cron expression information
     *
     * @param AbstractElement $element
     * @return string
     */
    protected function _getElementHtml(AbstractElement $element): string
    {
        $html = '<div style="background: #f8f8f8; border: 1px solid #ddd; padding: 15px; border-radius: 4px; font-family: monospace;">';
        
        // Header
        $html .= '<div style="font-weight: bold; margin-bottom: 10px; color: #333; font-size: 14px;">';
        $html .= '📅 Cron Expression Format Guide';
        $html .= '</div>';
        
        // Format explanation
        $html .= '<div style="margin-bottom: 12px; color: #666;">';
        $html .= '<strong>Format:</strong> <code>* * * * *</code><br>';
        $html .= '<code>│ │ │ │ │</code><br>';
        $html .= '<code>│ │ │ │ └─── Day of week (0-7, Sunday = 0 or 7)</code><br>';
        $html .= '<code>│ │ │ └───── Month (1-12)</code><br>';
        $html .= '<code>│ │ └─────── Day of month (1-31)</code><br>';
        $html .= '<code>│ └───────── Hour (0-23)</code><br>';
        $html .= '<code>└─────────── Minute (0-59)</code>';
        $html .= '</div>';
        
        // Special characters
        $html .= '<div style="margin-bottom: 12px;">';
        $html .= '<strong>Special Characters:</strong><br>';
        $html .= '<code>*</code> - Any value<br>';
        $html .= '<code>,</code> - Value list separator (1,3,5)<br>';
        $html .= '<code>-</code> - Range of values (1-5)<br>';
        $html .= '<code>/</code> - Step values (*/2 = every 2nd)<br>';
        $html .= '</div>';
        
        // Examples
        $html .= '<div style="margin-bottom: 12px;">';
        $html .= '<strong>Common Examples:</strong><br>';
        $html .= '<code>0 2 * * *</code> - Daily at 2:00 AM<br>';
        $html .= '<code>*/15 * * * *</code> - Every 15 minutes<br>';
        $html .= '<code>*/30 * * * *</code> - Every 30 minutes<br>';
        $html .= '<code>0 */2 * * *</code> - Every 2 hours<br>';
        $html .= '<code>0 0 * * 0</code> - Weekly on Sunday at midnight<br>';
        $html .= '<code>0 0 1 * *</code> - Monthly on 1st day at midnight<br>';
        $html .= '</div>';
        
        // Current defaults
        $html .= '<div style="border-top: 1px solid #ddd; padding-top: 10px; margin-top: 10px;">';
        $html .= '<strong>Current Default Schedules:</strong><br>';
        $html .= '<code>Categories:</code> 0 2 * * * (daily at 2:00 AM)<br>';
        $html .= '<code>Events:</code> */15 * * * * (every 15 minutes)<br>';
        $html .= '<code>Offers:</code> 0 3 * * * (daily at 3:00 AM)<br>';
        $html .= '<code>Orders:</code> */30 * * * * (every 30 minutes)<br>';
        $html .= '<code>Updated Offers:</code> */5 * * * * (every 5 minutes)<br>';
        $html .= '<code>Offer Data:</code> */10 * * * * (every 10 minutes)<br>';
        $html .= '</div>';
        
        // Warning
        $html .= '<div style="border-top: 1px solid #ddd; padding-top: 10px; margin-top: 10px; color: #ff6600; font-weight: bold;">';
        $html .= '⚠️ Note: Changes require cache flush and cron restart to take effect.';
        $html .= '</div>';
        
        $html .= '</div>';
        
        return $html;
    }
}
