<?php
declare(strict_types=1);

namespace Inpost\VonHalsky\Controller\Adminhtml\Offer;

use Magento\Backend\App\Action;
use Magento\Framework\Controller\ResultFactory;

class NewAction extends Action
{
    public const ADMIN_RESOURCE = 'Inpost_VonHalsky::offers';

    public function execute()
    {
        // Forward internally to the edit controller
        return $this->resultFactory->create(ResultFactory::TYPE_FORWARD)->forward('edit');
    }
}
