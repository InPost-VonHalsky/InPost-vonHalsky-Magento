<?php
declare(strict_types=1);

namespace Inpost\VonHalsky\Controller\Adminhtml\Attribute;

use Magento\Backend\App\Action;
use Magento\Backend\App\Action\Context;
use Magento\Framework\Controller\Result\Redirect;

/**
 * Attribute mapping index — redirects to Category Mapping listing.
 *
 * Attribute mappings are managed within the context of a category mapping,
 * so there is no standalone attribute index page. This controller exists to
 * handle the "Back" button in the attribute mapping edit form
 * (inpost_attribute_mapping_form.xml → <url path="* /*\/index"/>).
 */
class Index extends Action
{
    public const ADMIN_RESOURCE = 'Inpost_VonHalsky::attributes';

    public function __construct(Context $context)
    {
        parent::__construct($context);
    }

    /**
     * Redirect to the Category Mapping listing page
     */
    public function execute(): Redirect
    {
        return $this->resultRedirectFactory->create()
            ->setPath('inpost_vonhalsky/categorymapping/index');
    }
}
