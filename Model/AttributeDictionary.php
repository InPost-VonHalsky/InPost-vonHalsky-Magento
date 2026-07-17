<?php
declare(strict_types=1);

namespace Inpost\VonHalsky\Model;

use Magento\Framework\Model\AbstractModel;

class AttributeDictionary extends AbstractModel
{
    protected function _construct(): void
    {
        $this->_init(\Inpost\VonHalsky\Model\ResourceModel\AttributeDictionary::class);
    }

    public function getAttributeEntityId(): ?int
    {
        return $this->getData('attribute_entity_id') ? (int)$this->getData('attribute_entity_id') : null;
    }

    public function setAttributeEntityId(int $id): self
    {
        return $this->setData('attribute_entity_id', $id);
    }

    public function getInpostDictionaryOptionId(): ?string
    {
        return $this->getData('inpost_dictionary_option_id');
    }

    public function setInpostDictionaryOptionId(string $id): self
    {
        return $this->setData('inpost_dictionary_option_id', $id);
    }

    public function getLang(): ?string
    {
        return $this->getData('lang');
    }

    public function setLang(?string $lang): self
    {
        return $this->setData('lang', $lang);
    }

    public function getValue(): ?string
    {
        return $this->getData('value');
    }

    public function setValue(string $value): self
    {
        return $this->setData('value', $value);
    }

    public function getActive(): bool
    {
        return (bool)$this->getData('active');
    }

    public function setActive(bool $active): self
    {
        return $this->setData('active', $active ? 1 : 0);
    }

    public function getCreatedAt(): ?string
    {
        return $this->getData('created_at');
    }

    public function getUpdatedAt(): ?string
    {
        return $this->getData('updated_at');
    }
}
