<?php
declare(strict_types=1);

namespace Inpost\VonHalsky\Model;

use Magento\Framework\ObjectManagerInterface;

class AttributeFactory
{
    public function __construct(
        private readonly ObjectManagerInterface $objectManager
    ) {
    }

    public function create(array $data = []): Attribute
    {
        return $this->objectManager->create(Attribute::class, $data);
    }
}
