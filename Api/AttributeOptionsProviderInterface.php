<?php
declare(strict_types=1);

namespace Inpost\VonHalsky\Api;

interface AttributeOptionsProviderInterface
{
    /**
     * Get possible options for a VonHalsky attribute
     *
     * @param int $attributeMappingId
     * @return array [['value' => 'green', 'label' => 'Green'], ...]
     */
    public function getOptions(int $attributeMappingId): array;
}
