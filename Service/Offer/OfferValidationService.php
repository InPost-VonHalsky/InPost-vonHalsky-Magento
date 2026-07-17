<?php
declare(strict_types=1);

namespace Inpost\VonHalsky\Service\Offer;

use Psr\Log\LoggerInterface;

/**
 * Centralized validation service for offer data
 * 
 * Validates:
 * - EAN/GTIN codes (format, length, checksum)
 * - International phone numbers (E.164 format)
 * - Manufacturer data
 * - Product information
 */
class OfferValidationService
{
    public function __construct(
        private readonly LoggerInterface $logger
    ) {
    }

    /**
     * Validate EAN/GTIN code
     *
     * @param string|null $ean
     * @param bool $required Whether EAN is required (true in edit mode)
     * @return string|null Error message if invalid, null if valid
     */
    public function validateEan(?string $ean, bool $required = true): ?string
    {
        // Check if empty
        if ($ean === null || trim($ean) === '') {
            return $required ? 'EAN is required in edit mode.' : null;
        }

        $ean = trim($ean);

        // Check if only digits
        if (!ctype_digit($ean)) {
            return 'Invalid EAN/GTIN format: only digits allowed (0-9).';
        }

        // Check valid length
        $length = strlen($ean);
        $validLengths = [8, 12, 13, 14];

        if (!in_array($length, $validLengths, true)) {
            return 'Invalid EAN/GTIN length: supported lengths are 8 (EAN-8), 12 (UPC-A), 13 (EAN-13), or 14 (GTIN-14).';
        }

        // Validate checksum
        if (!$this->validateEanChecksum($ean)) {
            return 'Invalid EAN/GTIN checksum. The check digit is incorrect.';
        }

        return null;
    }

    /**
     * Validate EAN/GTIN checksum using modulo 10 algorithm
     *
     * Algorithm:
     * 1. Remove check digit (last digit)
     * 2. From right to left, multiply digits alternately by 1 and 3
     * 3. Sum all products
     * 4. Calculate check digit: (10 - (sum % 10)) % 10
     * 5. Compare with actual check digit
     *
     * @param string $ean The EAN/GTIN code to validate
     * @return bool True if checksum is valid, false otherwise
     */
    private function validateEanChecksum(string $ean): bool
    {
        // Convert string to array of individual digits
        $digits = str_split($ean);

        // Remove and store the check digit (last digit)
        $checkDigit = (int) array_pop($digits);

        $sum = 0;
        $multiplier = 3; // Start with 3 for rightmost digit (EAN-13 standard)

        // Process digits from right to left, alternating multiplier between 3 and 1
        for ($i = count($digits) - 1; $i >= 0; $i--) {
            $sum += (int) $digits[$i] * $multiplier;
            $multiplier = $multiplier === 1 ? 3 : 1; // Toggle between 1 and 3
        }

        // Calculate what the check digit should be
        $calculatedCheckDigit = (10 - ($sum % 10)) % 10;

        // Return true if calculated matches actual
        return $calculatedCheckDigit === $checkDigit;
    }

    /**
     * Validate international phone number (E.164 format subset)
     * Format: + followed by 3-15 digits
     *
     * @param string|null $phone
     * @param bool $required Whether phone is required
     * @return string|null Error message if invalid, null if valid
     */
    public function validateInternationalPhone(?string $phone, bool $required = false): ?string
    {
        // Null or empty is valid if not required
        if ($phone === null || trim($phone) === '') {
            return $required ? 'Phone number is required.' : null;
        }

        $phone = trim($phone);

        // Validate E.164 format: + followed by 3-15 digits
        if (!preg_match('/^\+\d{3,15}$/', $phone)) {
            return 'Invalid phone number. Use international format (e.g., +48123456789). Must start with + and contain 3-15 digits.';
        }

        return null;
    }

    /**
     * Validate manufacturer data
     *
     * @param array $manufacturerData Manufacturer fields
     * @param bool $requireAll Whether all fields are required (true in edit mode)
     * @param bool $requiresGpsr Whether GPSR compliance is required (false if product is exempt)
     * @return array Array of validation error messages
     */
    public function validateManufacturerData(array $manufacturerData, bool $requireAll = true, bool $requiresGpsr = true): array
    {
        $errors = [];

        // Validate manufacturer fields based on GPSR requirements
        if ($requireAll && $requiresGpsr) {
            // GPSR required: validate name, email, and country code as mandatory
            $name = isset($manufacturerData['name']) ? trim((string)$manufacturerData['name']) : '';
            if ($name === '') {
                $errors[] = 'Manufacturer name is required for GPSR compliance.';
            }

            $email = isset($manufacturerData['email']) ? trim((string)$manufacturerData['email']) : '';
            if ($email === '') {
                $errors[] = 'Manufacturer email is required for GPSR compliance.';
            } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
                // Validate email format if provided
                $errors[] = 'Invalid manufacturer email address.';
            }

            $countryCode = isset($manufacturerData['address_country_code']) ? trim((string)$manufacturerData['address_country_code']) : '';
            if ($countryCode === '') {
                $errors[] = 'Manufacturer country code is required for GPSR compliance.';
            } elseif (strlen($countryCode) !== 2 || !ctype_alpha($countryCode)) {
                // Validate country code format if provided
                $errors[] = 'Invalid country code. Must be 2 letters (ISO 3166-1 alpha-2 format).';
            }
        } else {
            // GPSR exempt OR not requiring all: only validate format if fields are provided
            // Validate email format if provided
            if (isset($manufacturerData['email']) && !empty($manufacturerData['email'])) {
                $email = trim((string)$manufacturerData['email']);
                if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
                    $errors[] = 'Invalid manufacturer email address.';
                }
            }

            // Validate country code format if provided
            if (isset($manufacturerData['address_country_code']) && !empty($manufacturerData['address_country_code'])) {
                $countryCode = trim((string)$manufacturerData['address_country_code']);
                if (strlen($countryCode) !== 2 || !ctype_alpha($countryCode)) {
                    $errors[] = 'Invalid country code. Must be 2 letters (ISO 3166-1 alpha-2 format).';
                }
            }
        }

        // Validate phone if provided (optional in all cases)
        if (isset($manufacturerData['phone']) && !empty($manufacturerData['phone'])) {
            $phoneError = $this->validateInternationalPhone($manufacturerData['phone'], false);
            if ($phoneError !== null) {
                $errors[] = 'Manufacturer phone: ' . $phoneError;
            }
        }

        // Validate website if provided (optional in all cases)
        if (isset($manufacturerData['website']) && !empty($manufacturerData['website'])) {
            $website = trim((string)$manufacturerData['website']);
            if (!filter_var($website, FILTER_VALIDATE_URL)) {
                $errors[] = 'Invalid manufacturer website URL.';
            }
        }

        return $errors;
    }

    /**
     * Returns true when brand + manufacturer product number together satisfy
     * the InPost API's alternative product identification requirement.
     */
    public function hasAlternativeIdentification(?string $brand, ?string $mpn): bool
    {
        return !empty(trim($brand ?? '')) && !empty(trim($mpn ?? ''));
    }

    /**
     * Validate product information
     *
     * @param array $productInfo Product fields
     * @param bool $isEditMode Whether in edit mode (stricter validation)
     * @return array Array of validation error messages
     */
    public function validateProductInfo(array $productInfo, bool $isEditMode = true): array
    {
        $errors = [];

        $brand = isset($productInfo['brand']) ? trim((string)$productInfo['brand']) : '';
        $mpn   = isset($productInfo['manufacturer_product_number']) ? trim((string)$productInfo['manufacturer_product_number']) : '';

        // Validate required fields for API (ProductInfoProposal)
        if ($isEditMode) {
            // Name is required
            $name = isset($productInfo['name']) ? trim((string)$productInfo['name']) : '';
            if ($name === '') {
                $errors[] = 'Product name is required.';
            }

            // Description is required
            $description = isset($productInfo['description']) ? trim((string)$productInfo['description']) : '';
            if ($description === '') {
                $errors[] = 'Product description is required.';
            }

            // Brand is required
            if ($brand === '') {
                $errors[] = 'Product brand is required.';
            }
        }

        // EAN is required in edit mode unless brand + MPN provide alternative identification
        $ean = $productInfo['ean'] ?? null;
        $eanRequired = $isEditMode && !$this->hasAlternativeIdentification($brand, $mpn);

        if ($eanRequired && ($ean === null || trim((string)$ean) === '')) {
            $errors[] = 'Fill in EAN or provide both Brand and Manufacturer Product Number.';
        } elseif ($ean !== null && trim((string)$ean) !== '') {
            $eanError = $this->validateEan($ean, false);
            if ($eanError !== null) {
                $errors[] = $eanError;
            }
        }

        // Validate dimensions if provided (must be positive integers)
        $dimensionFields = ['width', 'height', 'length', 'weight'];
        foreach ($dimensionFields as $field) {
            if (isset($productInfo[$field]) && $productInfo[$field] !== null && $productInfo[$field] !== '') {
                $value = $productInfo[$field];
                if (!is_numeric($value) || $value < 0) {
                    $errors[] = "Product {$field} must be a positive number.";
                }
            }
        }

        return $errors;
    }

    /**
     * Validate complete offer data for save action
     *
     * @param array $data Form data
     * @param bool $isEditMode Whether editing existing offer
     * @return array Array of validation error messages
     */
    public function validateOfferForSave(array $data, bool $isEditMode = true): array
    {
        $errors = [];

        // Validate product ID
        if (empty($data['product_id'])) {
            $errors[] = 'Product ID is required.';
        }

        // Validate store organization.
        // Only required when creating a new offer. In edit mode the store/organization is
        // immutable and locked in the UI, so it is derived from the persisted offer record
        // rather than the POST — see Controller/Adminhtml/Offer/Save.php.
        if (!$isEditMode && empty($data['store_organization'])) {
            $errors[] = 'Store organization is required.';
        }

        // Extract and validate product info
        $productInfo = [
            'name' => $data['product_name'] ?? null,
            'brand' => $data['product_brand'] ?? null,
            'model' => $data['product_model'] ?? null,
            'ean' => $data['product_ean'] ?? null,
            'manufacturer_product_number' => $data['product_dimension_manufacturer_product_number'] ?? null,
            'description' => $data['product_description'] ?? null,
            'width' => $data['product_dimension_width'] ?? null,
            'height' => $data['product_dimension_height'] ?? null,
            'length' => $data['product_dimension_length'] ?? null,
            'weight' => $data['product_dimension_weight'] ?? null,
        ];

        $productErrors = $this->validateProductInfo($productInfo, $isEditMode);
        $errors = array_merge($errors, $productErrors);

        // Extract and validate manufacturer data
        $manufacturerData = [
            'name' => $data['manufacturer_name'] ?? null,
            'address_street' => $data['manufacturer_address_street'] ?? null,
            'address_building_number' => $data['manufacturer_address_building_number'] ?? null,
            'address_city' => $data['manufacturer_address_city'] ?? null,
            'address_postal_code' => $data['manufacturer_address_postal_code'] ?? null,
            'address_country_code' => $data['manufacturer_address_country_code'] ?? null,
            'phone' => $data['manufacturer_phone'] ?? null,
            'email' => $data['manufacturer_email'] ?? null,
            'website' => $data['manufacturer_website'] ?? null,
        ];

        // Check GPSR requirement - default to "required" if not explicitly set to exempt
        // If does_not_require_info is missing, empty, or '0', then GPSR IS required
        $gpsrData = $data['gpsr'] ?? [];
        $requiresGpsr = !isset($gpsrData['does_not_require_info']) || 
                        empty($gpsrData['does_not_require_info']) ||
                        $gpsrData['does_not_require_info'] === '0';

        $manufacturerErrors = $this->validateManufacturerData($manufacturerData, $isEditMode, $requiresGpsr);
        $errors = array_merge($errors, $manufacturerErrors);

        return $errors;
    }

    /**
     * Log validation results
     *
     * @param array $errors
     * @param string $context
     * @return void
     */
    public function logValidationResults(array $errors, string $context = 'validation'): void
    {
        if ($errors === []) {
            $this->logger->info("Validation passed: {$context}");
        } else {
            $this->logger->warning("Validation failed: {$context}", [
                'errors' => $errors,
                'error_count' => count($errors)
            ]);
        }
    }
}
