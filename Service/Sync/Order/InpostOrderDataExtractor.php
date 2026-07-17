<?php
declare(strict_types=1);

namespace Inpost\VonHalsky\Service\Sync\Order;

use Inpost\VonHalsky\Model\Delivery\DeliveryType;

/**
 * Service responsible for extracting and normalizing data from InPost API responses
 */
class InpostOrderDataExtractor
{
    /**
     * Normalize order data from different sources
     *
     * @return array
     */
    public function normalizeOrderData(mixed $orderData): array
    {
        if (is_object($orderData)) {
            // Handle API object response
            $normalizedData = [
                'id' => method_exists($orderData, 'getId') ? $orderData->getId() : ($orderData->id ?? uniqid()),
                'status' => method_exists($orderData, 'getStatus') ? $orderData->getStatus() : ($orderData->status ?? 'unknown'),
                'organization_id' => method_exists($orderData, 'getOrganizationId') ? $orderData->getOrganizationId() : ($orderData->organizationId ?? null),
                'created_at' => method_exists($orderData, 'getCreatedAt') ? $orderData->getCreatedAt() : ($orderData->createdAt ?? date('Y-m-d H:i:s')),
                'updated_at' => method_exists($orderData, 'getUpdatedAt') ? $orderData->getUpdatedAt() : ($orderData->updatedAt ?? date('Y-m-d H:i:s')),
            ];

            // Extract customer data using SDK getter methods
            $customer = method_exists($orderData, 'getCustomer') ? $orderData->getCustomer() : null;
            if ($customer) {
                $normalizedData['customer'] = $this->extractCustomerData($customer);

                // Extract address from customer
                $address = method_exists($customer, 'getAddress') ? $customer->getAddress() : null;
                if ($address) {
                    $normalizedData['address'] = $this->extractAddressFromObject($address);
                }
            } else {
                // Fallback if no customer data
                $normalizedData['customer'] = [
                    'firstName' => 'InPost',
                    'lastName' => 'Customer',
                    'name' => 'InPost Customer',
                    'email' => 'noreply@inpost.com',
                    'phoneNumber' => '+48000000000'
                ];
            }

            // Extract delivery data using SDK getter method
            $delivery = method_exists($orderData, 'getDelivery') ? $orderData->getDelivery() : null;
            if ($delivery) {
                $normalizedData['delivery'] = $this->extractDeliveryData($delivery);
            }

            // Extract price data using SDK getter method
            $price = method_exists($orderData, 'getFinalPrice') ? $orderData->getFinalPrice() : null;
            if ($price) {
                $normalizedData['price'] = $this->extractPriceData($price);
                $normalizedData['total'] = [
                    'amount' => $normalizedData['price']['amount'] ?? 0,
                    'currency' => $normalizedData['price']['currency'] ?? 'PLN',
                ];
            } else {
                // Fallback - calculate from summary or legacy structure
                $normalizedData['total'] = [
                    'amount' => $this->extractTotalAmount($orderData),
                    'currency' => $this->extractTotalCurrency($orderData),
                ];
            }

            // Extract order lines using SDK getter method
            $orderLines = method_exists($orderData, 'getOrderLines') ? $orderData->getOrderLines() : null;
            if ($orderLines) {
                $normalizedData['orderLines'] = $orderLines;
                $normalizedData['items'] = $orderLines;
            } else {
                $normalizedData['orderLines'] = [];
                $normalizedData['items'] = [];
            }

            // Extract payment details using SDK getter method
            $paymentDetails = method_exists($orderData, 'getPaymentDetails') ? $orderData->getPaymentDetails() : null;
            if ($paymentDetails) {
                $normalizedData['paymentDetails'] = $this->extractPaymentDetails($paymentDetails);
            }

            // Extract invoice data using SDK getter method
            $invoice = method_exists($orderData, 'getInvoice') ? $orderData->getInvoice() : null;
            if ($invoice) {
                $normalizedData['invoice'] = $invoice;
            }

            // Extract comment using SDK getter method
            $comment = method_exists($orderData, 'getComment') ? $orderData->getComment() : null;
            if ($comment) {
                $normalizedData['comment'] = $comment;
            }

            return $normalizedData;
        }

        // Handle array response
        if (is_array($orderData)) {
            $normalizedData = [
                'id' => $orderData['id'] ?? uniqid(),
                'status' => $orderData['status'] ?? 'unknown',
                'organization_id' => $orderData['organization_id'] ?? $orderData['organizationId'] ?? null,
                'created_at' => $orderData['created_at'] ?? $orderData['createdAt'] ?? date('Y-m-d H:i:s'),
                'updated_at' => $orderData['updated_at'] ?? $orderData['updatedAt'] ?? date('Y-m-d H:i:s'),
            ];

            // Extract customer data (replaces buyer)
            if (isset($orderData['customer'])) {
                $customer = $orderData['customer'];
                $normalizedData['customer'] = $this->extractCustomerData($customer);
                $normalizedData['buyer'] = $normalizedData['customer']; // backward compatibility

                // Extract address from customer->address (handle both object and array)
                if (is_object($customer) && isset($customer->address)) {
                    $normalizedData['address'] = $this->extractAddressFromObject($customer->address);
                } elseif (is_array($customer) && isset($customer['address'])) {
                    $normalizedData['address'] = $this->extractAddressFromObject($customer['address']);
                }
            } elseif (isset($orderData['buyer'])) {
                $normalizedData['buyer'] = $orderData['buyer'];
                $normalizedData['customer'] = $orderData['buyer'];
            } else {
                $normalizedData['customer'] = $normalizedData['buyer'] = [
                    'firstName' => 'InPost',
                    'lastName' => 'Customer',
                    'email' => 'noreply@inpost.com',
                    'phoneNumber' => '000-000-000'
                ];
            }

            // Extract delivery data
            if (isset($orderData['delivery'])) {
                $normalizedData['delivery'] = $this->extractDeliveryData($orderData['delivery']);
            }

            // Extract price data (finalPrice)
            if (isset($orderData['price'])) {
                $normalizedData['price'] = $this->extractPriceData($orderData['price']);
                $normalizedData['total'] = [
                    'amount' => $normalizedData['price']['amount'] ?? 0,
                    'currency' => $normalizedData['price']['currency'] ?? 'PLN',
                ];
            } elseif (isset($orderData['finalPrice'])) {
                $normalizedData['finalPrice'] = $this->extractPriceData($orderData['finalPrice']);
                $normalizedData['total'] = [
                    'amount' => $normalizedData['finalPrice']['amount'] ?? 0,
                    'currency' => $normalizedData['finalPrice']['currency'] ?? 'PLN',
                ];
            } else {
                $normalizedData['total'] = $orderData['total'] ?? ['amount' => 0, 'currency' => 'PLN'];
            }

            // Extract order lines (items)
            if (isset($orderData['orderLines'])) {
                $normalizedData['orderLines'] = $orderData['orderLines'];
                $normalizedData['items'] = $orderData['orderLines']; // backward compatibility
            } else {
                $normalizedData['items'] = $orderData['lineItems'] ?? $orderData['items'] ?? [];
                $normalizedData['orderLines'] = $normalizedData['items'];
            }

            // Extract payment details
            if (isset($orderData['paymentDetails'])) {
                $normalizedData['paymentDetails'] = $this->extractPaymentDetails($orderData['paymentDetails']);
            }

            // Extract invoice data
            if (isset($orderData['invoice'])) {
                $normalizedData['invoice'] = $orderData['invoice'];
            }

            // Extract comment
            if (isset($orderData['comment'])) {
                $normalizedData['comment'] = $orderData['comment'];
            }

            return $normalizedData;
        }

        // Fallback for any other type
        return [
            'id' => uniqid(),
            'status' => 'unknown',
            'organization_id' => null,
            'customer' => [
                'firstName' => 'InPost',
                'lastName' => 'Customer',
                'email' => 'noreply@inpost.com',
                'phoneNumber' => '000-000-000'
            ],
            'buyer' => [
                'firstName' => 'InPost',
                'lastName' => 'Customer',
                'email' => 'noreply@inpost.com',
                'phoneNumber' => '000-000-000'
            ],
            'total' => ['amount' => 0, 'currency' => 'PLN'],
            'items' => [],
            'orderLines' => [],
            'created_at' => date('Y-m-d H:i:s'),
            'updated_at' => date('Y-m-d H:i:s'),
        ];
    }

    /**
     * Extract total amount from order data
     */
    public function extractTotalAmount($orderData): float
    {
        // If data is already normalized array, use 'total' key directly
        if (is_array($orderData)) {
            // Check normalized structure first (from normalizeOrderData)
            if (isset($orderData['total']['amount'])) {
                return (float)$orderData['total']['amount'];
            }

            // Check price structure (alternative normalized format)
            if (isset($orderData['price']['amount'])) {
                return (float)$orderData['price']['amount'];
            }

            // Handle mixed data types in array - summary might contain objects
            if (isset($orderData['summary'])) {
                $summary = $orderData['summary'];

                // Check finalPrice first
                if (is_object($summary) && isset($summary->finalPrice->amount)) {
                    return (float)$summary->finalPrice->amount;
                } elseif (is_array($summary) && isset($summary['finalPrice']['amount'])) {
                    return (float)$summary['finalPrice']['amount'];
                } elseif (is_array($summary) && isset($summary['finalPrice']) && is_object($summary['finalPrice']) && isset($summary['finalPrice']->amount)) {
                    return (float)$summary['finalPrice']->amount;
                }

                // Check sum as fallback
                if (is_object($summary) && isset($summary->sum->amount)) {
                    return (float)$summary->sum->amount;
                } elseif (is_array($summary) && isset($summary['sum']['amount'])) {
                    return (float)$summary['sum']['amount'];
                } elseif (is_array($summary) && isset($summary['sum']) && is_object($summary['sum']) && isset($summary['sum']->amount)) {
                    return (float)$summary['sum']->amount;
                }
            }
        }

        // Handle SDK object (before normalization)
        if (is_object($orderData)) {
            // Try using getter method first
            if (method_exists($orderData, 'getPrice')) {
                $price = $orderData->getPrice();
                if ($price && method_exists($price, 'getAmount')) {
                    return (float)$price->getAmount();
                }
            }

            // Try legacy property access as fallback
            // Try summary.finalPrice.amount first
            if (isset($orderData->summary->finalPrice->amount)) {
                return (float)$orderData->summary->finalPrice->amount;
            }
            // Try summary.sum.amount as fallback
            if (isset($orderData->summary->sum->amount)) {
                return (float)$orderData->summary->sum->amount;
            }
            // Try old total structure
            if (isset($orderData->total->amount)) {
                return (float)$orderData->total->amount;
            }
        }

        return 0.0;
    }

    /**
     * Extract total currency from order data
     */
    public function extractTotalCurrency($orderData): string
    {
        // If data is already normalized array, use 'total' key directly
        if (is_array($orderData)) {
            // Check normalized structure first (from normalizeOrderData)
            if (isset($orderData['total']['currency'])) {
                return $orderData['total']['currency'];
            }

            // Check price structure (alternative normalized format)
            if (isset($orderData['price']['currency'])) {
                return $orderData['price']['currency'];
            }

            // Handle mixed data types in array - summary might contain objects
            if (isset($orderData['summary'])) {
                $summary = $orderData['summary'];

                // Check finalPrice first
                if (is_object($summary) && isset($summary->finalPrice->currency)) {
                    return $summary->finalPrice->currency;
                } elseif (is_array($summary) && isset($summary['finalPrice']['currency'])) {
                    return $summary['finalPrice']['currency'];
                } elseif (is_array($summary) && isset($summary['finalPrice']) && is_object($summary['finalPrice']) && isset($summary['finalPrice']->currency)) {
                    return $summary['finalPrice']->currency;
                }

                // Check sum as fallback
                if (is_object($summary) && isset($summary->sum->currency)) {
                    return $summary->sum->currency;
                } elseif (is_array($summary) && isset($summary['sum']['currency'])) {
                    return $summary['sum']['currency'];
                } elseif (is_array($summary) && isset($summary['sum']) && is_object($summary['sum']) && isset($summary['sum']->currency)) {
                    return $summary['sum']->currency;
                }
            }

            // Try old total structure
            if (isset($orderData['total'])) {
                $total = $orderData['total'];
                if (is_object($total) && isset($total->currency)) {
                    return $total->currency;
                } elseif (is_array($total) && isset($total['currency'])) {
                    return $total['currency'];
                }
            }
        }

        // Handle SDK object (before normalization)
        if (is_object($orderData)) {
            // Try using getter method first
            if (method_exists($orderData, 'getPrice')) {
                $price = $orderData->getPrice();
                if ($price && method_exists($price, 'getCurrency')) {
                    return $price->getCurrency();
                }
            }

            // Try legacy property access as fallback
            // Try summary.finalPrice.currency first
            if (isset($orderData->summary->finalPrice->currency)) {
                return $orderData->summary->finalPrice->currency;
            }
            // Try summary.sum.currency as fallback
            if (isset($orderData->summary->sum->currency)) {
                return $orderData->summary->sum->currency;
            }
            // Try old total structure
            if (isset($orderData->total->currency)) {
                return $orderData->total->currency;
            }
        }

        return 'PLN';
    }

    /**
     * Extract pricing amount from pricing object/array (originalPrice or finalPrice)
     *
     * @return float
     */
    public function extractPricingAmount(mixed $pricing): float
    {
        if (is_object($pricing)) {
            // Try originalPrice first, then finalPrice
            if (isset($pricing->originalPrice->amount)) {
                return (float)$pricing->originalPrice->amount;
            }
            if (isset($pricing->finalPrice->amount)) {
                return (float)$pricing->finalPrice->amount;
            }
        } elseif (is_array($pricing)) {
            // Try originalPrice first, then finalPrice
            if (isset($pricing['originalPrice']['amount'])) {
                return (float)$pricing['originalPrice']['amount'];
            }
            if (isset($pricing['finalPrice']['amount'])) {
                return (float)$pricing['finalPrice']['amount'];
            }
        }

        return 0.0;
    }

    /**
     * Extract buyer data from normalized InPost order data
     * Uses customer data from normalized order array
     *
     * @return array
     */
    public function extractBuyerData(mixed $orderData): array
    {
        // Use normalized customer data if available
        if (is_array($orderData) && isset($orderData['customer'])) {
            return $orderData['customer'];
        }

        // Fallback
        return [
            'firstName' => 'InPost',
            'lastName' => 'Customer',
            'name' => 'InPost Customer',
            'email' => 'noreply@inpost.com',
            'phoneNumber' => '+48000000000'
        ];
    }

    /**
     * Extract address data from buyer or order data
     *
     * @param string $type 'billing' or 'shipping'
     * @return array
     */
    public function extractAddressData(mixed $orderData, string $type = 'billing'): array
    {
        // Convert object to array if needed
        if (is_object($orderData)) {
            $orderData = (array)$orderData;
        }

        return [
            'firstName' => $address['firstName'] ?? $this->extractBuyerData($orderData)['firstName'],
            'lastName' => $address['lastName'] ?? $this->extractBuyerData($orderData)['lastName'],
            'street' => $orderData['address']['street'] ?? 'InPost Order Address',
            'city' => $orderData['address']['city'] ?? 'InPost City',
            'postCode' => $orderData['address']['postCode'] ?? '00-000',
            'countryCode' => strtoupper($orderData['address']['countryCode'] ?? 'PL'),
            'regionCode' =>$orderData['address']['state'] ?? null,
            'phoneNumber' => $orderData['buyer']['phoneNumber'] ?? $this->extractBuyerData($orderData)['phoneNumber'],
            'email' => $orderData['buyer']['email'] ?? $this->extractBuyerData($orderData)['email'],
            'building' => $orderData['address']['building'] ?? '',
            'flat' => $orderData['address']['flat'] ?? ''
        ];
    }

    /**
     * Map country code to valid Magento country code
     *
     * @param string $inpostCountryCode
     * @return string
     */
    public function mapCountryCode(string $inpostCountryCode): string
    {
        $mapping = [
            'PL' => 'PL',
            'GB' => 'GB',
            'UK' => 'GB',
            'DE' => 'DE',
            'FR' => 'FR',
            'IT' => 'IT',
            'ES' => 'ES',
            'CZ' => 'CZ',
            'SK' => 'SK',
            'HU' => 'HU',
            'AT' => 'AT',
            'NL' => 'NL',
            'BE' => 'BE'
        ];

        return $mapping[strtoupper($inpostCountryCode)] ?? 'PL';
    }

    /**
     * Map region/state code to valid Magento region code for given country
     *
     * @param string|null $regionCode
     * @param string $countryCode
     * @return string|null
     */
    public function mapRegionCode(?string $regionCode, string $countryCode): ?string
    {
        if ($regionCode === null || $regionCode === '' || $regionCode === '0') {
            return null;
        }

        // For now, just return the region code as-is
        // This could be extended with more sophisticated mapping if needed
        return $regionCode;
    }

    /**
     * Extract customer data from InPost order using SDK getter methods
     *
     * @param mixed $customer
     * @return array
     */
    private function extractCustomerData(mixed $customer): array
    {
        if (is_object($customer)) {
            $firstName = method_exists($customer, 'getFirstName') ? ($customer->getFirstName() ?? 'InPost') : 'InPost';
            $lastName = method_exists($customer, 'getLastName') ? ($customer->getLastName() ?? 'Customer') : 'Customer';
            $email = method_exists($customer, 'getEmail') ? ($customer->getEmail() ?? 'noreply@inpost.com') : 'noreply@inpost.com';
            $phone = method_exists($customer, 'getPhoneNumber') ? ($customer->getPhoneNumber() ?? '+48000000000') : '+48000000000';

            return [
                'email' => $email,
                'firstName' => $firstName,
                'lastName' => $lastName,
                'name' => trim($firstName . ' ' . $lastName),
                'phoneNumber' => $phone
            ];
        }

        return [
            'email' => 'noreply@inpost.com',
            'firstName' => 'InPost',
            'lastName' => 'Customer',
            'name' => 'InPost Customer',
            'phoneNumber' => '+48000000000'
        ];
    }

    /**
     * Extract delivery data from InPost order using SDK getter methods
     *
     * @param mixed $delivery
     * @return array
     */
    private function extractDeliveryData(mixed $delivery): array
    {
        if (is_object($delivery)) {
            $name = method_exists($delivery, 'getName') ? $delivery->getName() : '';
            $deliveryType = method_exists($delivery, 'getDeliveryType') ? $delivery->getDeliveryType() : DeliveryType::APM;
            $parcels = method_exists($delivery, 'getParcels') ? $delivery->getParcels() : [];
            $deliveryPoint = method_exists($delivery, 'getDeliveryPoint') ? $delivery->getDeliveryPoint() : null;
            $address = method_exists($delivery, 'getAddress') ? $delivery->getAddress() : null;
            $email = method_exists($delivery, 'getEmail') ? $delivery->getEmail() : null;
            $phoneNumber = method_exists($delivery, 'getPhoneNumber') ? $delivery->getPhoneNumber() : null;

            // Delivery price (Money) from the InPost API schema (Delivery.price). Captured so the
            // shipping cost can be applied to the Magento order and shown in the admin view.
            $deliveryPrice = method_exists($delivery, 'getPrice') ? $delivery->getPrice() : null;

            return [
                'name' => $name ?? '',
                'deliveryType' => $deliveryType ?? DeliveryType::APM,
                'parcels' => $parcels ?? [],
                'deliveryPoint' => $deliveryPoint,
                'address' => $address ? $this->extractAddressFromObject($address) : null,
                'email' => $email,
                'phoneNumber' => $phoneNumber,
                'price' => $deliveryPrice ? $this->extractPriceData($deliveryPrice) : null
            ];
        }

        return [];
    }

    /**
     * Extract price data from InPost order using SDK getter methods
     *
     * @param mixed $price
     * @return array
     */
    private function extractPriceData(mixed $price): array
    {
        if (is_object($price)) {
            $amount = method_exists($price, 'getAmount') ? $price->getAmount() : 0;
            $currency = method_exists($price, 'getCurrency') ? $price->getCurrency() : 'PLN';

            return [
                'amount' => (float)($amount ?? 0),
                'currency' => $currency ?? 'PLN'
            ];
        }

        return ['amount' => 0, 'currency' => 'PLN'];
    }

    /**
     * Extract payment details from InPost order using SDK getter methods
     *
     * @param mixed $paymentDetails
     * @return array
     */
    private function extractPaymentDetails(mixed $paymentDetails): array
    {
        if (is_object($paymentDetails)) {
            $selectedPaymentType = method_exists($paymentDetails, 'getSelectedPaymentType')
                ? $paymentDetails->getSelectedPaymentType()
                : 'BLIK_CODE';
            $payments = method_exists($paymentDetails, 'getPayments')
                ? $paymentDetails->getPayments()
                : [];

            return [
                'selectedPaymentType' => $selectedPaymentType ?? 'BLIK_CODE',
                'payments' => $payments ?? []
            ];
        }

        return [];
    }

    /**
     * Extract address from object using SDK getter methods
     *
     * @param mixed $address
     * @return array
     */
    private function extractAddressFromObject(mixed $address): array
    {
        if (is_object($address)) {
            $street = method_exists($address, 'getStreet') ? $address->getStreet() : '';
            $city = method_exists($address, 'getCity') ? $address->getCity() : '';
            $postCode = method_exists($address, 'getPostCode') ? $address->getPostCode() : '00-000';
            $countryCode = method_exists($address, 'getCountryCode') ? $address->getCountryCode() : 'PL';
            $building = method_exists($address, 'getBuilding') ? $address->getBuilding() : '';
            $buildingNumber = method_exists($address, 'getBuildingNumber') ? $address->getBuildingNumber() : '';
            $flat = method_exists($address, 'getFlat') ? $address->getFlat() : '';
            $apartmentNumber = method_exists($address, 'getApartmentNumber') ? $address->getApartmentNumber() : '';
            $state = method_exists($address, 'getState') ? $address->getState() : null;
            $phone = method_exists($address, 'getPhone') ? $address->getPhone() : null;

            return [
                'street' => $street ?? '',
                'city' => $city ?? '',
                'postCode' => $postCode ?? '00-000',
                'countryCode' => $countryCode ?? 'PL',
                'building' => $building ?: $buildingNumber,
                'buildingNumber' => $buildingNumber ?: $building,
                'flat' => $flat ?: $apartmentNumber,
                'apartmentNumber' => $apartmentNumber ?: $flat,
                'state' => $state,
                'phone' => $phone
            ];
        }

        return [
            'street' => '',
            'city' => '',
            'postCode' => '00-000',
            'countryCode' => 'PL',
            'building' => '',
            'buildingNumber' => '',
            'flat' => '',
            'apartmentNumber' => '',
            'state' => null,
            'phone' => null
        ];
    }
}
