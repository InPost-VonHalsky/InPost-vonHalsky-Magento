<?php
declare(strict_types=1);

namespace Inpost\VonHalsky\Model;

use Magento\Framework\Model\AbstractModel;

class Attribute extends AbstractModel
{
    protected function _construct(): void
    {
        $this->_init(\Inpost\VonHalsky\Model\ResourceModel\Attribute::class);
    }

    public function getInpostAttributeId(): ?string
    {
        return $this->getData('inpost_attribute_id');
    }

    public function setInpostAttributeId(string $id): self
    {
        return $this->setData('inpost_attribute_id', $id);
    }

    public function getName(): ?string
    {
        return $this->getData('name');
    }

    public function setName(string $name): self
    {
        return $this->setData('name', $name);
    }

    public function getType(): ?string
    {
        return $this->getData('type');
    }

    public function setType(?string $type): self
    {
        return $this->setData('type', $type);
    }

    public function getLang(): ?string
    {
        return $this->getData('lang');
    }

    public function setLang(?string $lang): self
    {
        return $this->setData('lang', $lang);
    }

    public function getExpectedValue(): ?string
    {
        return $this->getData('expected_value');
    }

    public function setExpectedValue(?string $expectedValue): self
    {
        return $this->setData('expected_value', $expectedValue);
    }

    public function getDescription(): ?string
    {
        return $this->getData('description');
    }

    public function setDescription(?string $description): self
    {
        return $this->setData('description', $description);
    }

    public function getRequired(): bool
    {
        return (bool)$this->getData('required');
    }

    public function setRequired(bool $required): self
    {
        return $this->setData('required', $required ? 1 : 0);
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
