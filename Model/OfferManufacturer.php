<?php
declare(strict_types=1);

namespace Inpost\VonHalsky\Model;

use Magento\Framework\Model\AbstractModel;

class OfferManufacturer extends AbstractModel
{
    protected function _construct(): void
    {
        $this->_init(ResourceModel\OfferManufacturer::class);
    }

    public function getOfferId(): ?int
    {
        return $this->getData('offer_id') ? (int) $this->getData('offer_id') : null;
    }

    public function setOfferId(int $offerId): self
    {
        return $this->setData('offer_id', $offerId);
    }

    public function getName(): ?string
    {
        return $this->getData('name');
    }

    public function setName(?string $name): self
    {
        return $this->setData('name', $name);
    }

    public function getAddressStreet(): ?string
    {
        return $this->getData('address_street');
    }

    public function setAddressStreet(?string $street): self
    {
        return $this->setData('address_street', $street);
    }

    public function getAddressBuildingNumber(): ?string
    {
        return $this->getData('address_building_number');
    }

    public function setAddressBuildingNumber(?string $buildingNumber): self
    {
        return $this->setData('address_building_number', $buildingNumber);
    }

    public function getAddressApartmentNumber(): ?string
    {
        return $this->getData('address_apartment_number');
    }

    public function setAddressApartmentNumber(?string $apartmentNumber): self
    {
        return $this->setData('address_apartment_number', $apartmentNumber);
    }

    public function getAddressCity(): ?string
    {
        return $this->getData('address_city');
    }

    public function setAddressCity(?string $city): self
    {
        return $this->setData('address_city', $city);
    }

    public function getAddressPostalCode(): ?string
    {
        return $this->getData('address_postal_code');
    }

    public function setAddressPostalCode(?string $postalCode): self
    {
        return $this->setData('address_postal_code', $postalCode);
    }

    public function getAddressCountryCode(): ?string
    {
        return $this->getData('address_country_code');
    }

    public function setAddressCountryCode(?string $countryCode): self
    {
        // Auto-uppercase country code to ensure ISO 3166-1 alpha-2 compliance
        return $this->setData('address_country_code',
            $countryCode ? strtoupper($countryCode) : null
        );
    }

    public function getPhone(): ?string
    {
        return $this->getData('phone');
    }

    public function setPhone(?string $phone): self
    {
        return $this->setData('phone', $phone);
    }

    public function getEmail(): ?string
    {
        return $this->getData('email');
    }

    public function setEmail(?string $email): self
    {
        return $this->setData('email', $email);
    }

    public function getWebsite(): ?string
    {
        return $this->getData('website');
    }

    public function setWebsite(?string $website): self
    {
        return $this->setData('website', $website);
    }
}
