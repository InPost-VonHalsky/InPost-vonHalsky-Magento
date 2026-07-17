<?php
declare(strict_types=1);

namespace Inpost\VonHalsky\Model;

use Magento\Framework\ObjectManagerInterface;

class AttributeDictionaryFactory
{
    public function __construct(
        private readonly ObjectManagerInterface $objectManager
    ) {
    }

    public function create(array $data = []): AttributeDictionary
    {
        return $this->objectManager->create(AttributeDictionary::class, $data);
    }
}
