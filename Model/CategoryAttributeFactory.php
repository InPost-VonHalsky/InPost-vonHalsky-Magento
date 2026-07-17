<?php
declare(strict_types=1);

namespace Inpost\VonHalsky\Model;

use Magento\Framework\ObjectManagerInterface;

class CategoryAttributeFactory
{
    public function __construct(
        private readonly ObjectManagerInterface $objectManager
    ) {
    }

    public function create(array $data = []): CategoryAttribute
    {
        return $this->objectManager->create(CategoryAttribute::class, $data);
    }
}
