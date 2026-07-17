<?php
declare(strict_types=1);

namespace Inpost\VonHalsky\Controller\Adminhtml\System\Config;

use Magento\Backend\App\Action;
use Magento\Backend\App\Action\Context;
use Magento\Framework\Controller\Result\Raw;
use Magento\Framework\Controller\Result\RawFactory;

class Connect extends Action
{
    /**
     * Authorization level of a basic admin session
     */
    public const ADMIN_RESOURCE = 'Inpost_VonHalsky::config';

    public function __construct(
        Context $context,
        private readonly RawFactory $resultRawFactory
    ) {
        parent::__construct($context);
    }

    /**
     * Execute action
     *
     * @return Raw
     */
    public function execute(): Raw
    {
        $result = $this->resultRawFactory->create();
        
        // For now, return a simple HTML content
        // This is where you'll implement the actual connection interface
        $html = '
        <div style="padding: 20px; min-height: 300px;">
            <h3 style="margin-bottom: 20px;">VonHalsky Connection</h3>
            <div style="background: #f8f9fa; padding: 15px; border-radius: 5px; margin-bottom: 20px;">
                <p><strong>Organization ID:</strong> f19df8bd-dde0-4a2f-90ed-9a9314878b22</p>
                <p><strong>Client ID:</strong> app-pmr3aalwun</p>
                <p><strong>API Portal:</strong> https://gokart-stage-public-api-portal.easypack24.net</p>
                <p><strong>Admin Account:</strong> test-user-integration-pl-3@inpost.pl</p>
            </div>
            <div style="text-align: center; margin: 40px 0;">
                <button type="button" style="background: #eb5202; color: white; border: none; padding: 10px 30px; border-radius: 5px; font-size: 16px; cursor: pointer;">
                    Connect to VonHalsky
                </button>
            </div>
            <div style="color: #666; font-size: 14px;">
                <p><em>This interface will be used to establish connection with VonHalsky API.</em></p>
            </div>
        </div>';
        
        $result->setContents($html);
        $result->setHeader('Content-Type', 'text/html');
        
        return $result;
    }
}
