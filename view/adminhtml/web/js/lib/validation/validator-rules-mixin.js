/**
 * Validator rules mixin for Magento UI components
 *
 * Registers custom validation rules for UI component forms:
 * - validate-ean-format: EAN/GTIN format and checksum validation
 * - validate-international-phone: International phone format validation
 *
 * @author VonHalsky
 */
define([
    'jquery',
    'mage/translate'
], function ($, $t) {
    'use strict';

    /**
     * Validate EAN/GTIN checksum using modulo 10 algorithm
     *
     * @param {string} ean - The EAN/GTIN code to validate
     * @returns {boolean} True if checksum is valid, false otherwise
     */
    function validateEanChecksum(ean) {
        // Convert string to array of numbers
        const digits = ean.split('').map(Number);

        // Remove and store the check digit (last digit)
        const checkDigit = digits.pop();

        let sum = 0;
        let multiplier = 3; // Start with 3 for rightmost digit (EAN-13 standard)

        // Process digits from right to left, alternating multiplier between 3 and 1
        for (let i = digits.length - 1; i >= 0; i--) {
            sum += digits[i] * multiplier;
            multiplier = multiplier === 1 ? 3 : 1; // Toggle between 1 and 3
        }

        // Calculate what the check digit should be
        const calculatedCheckDigit = (10 - (sum % 10)) % 10;

        // Return true if calculated matches actual
        return calculatedCheckDigit === checkDigit;
    }

    /**
     * Mixin to register custom validators for UI components
     */
    return function (validator) {
        /**
         * EAN/GTIN format and checksum validator
         *
         * Validates:
         * - Length must be 8, 12, 13, or 14 digits
         * - Only numeric digits allowed
         * - Check digit must be valid (modulo 10 algorithm)
         */
        validator.addRule(
            'validate-ean-format',
            function (value) {
                // Required in edit mode - no empty values allowed
                if (!value || value.trim() === '') {
                    return false;
                }

                value = value.trim();

                // Check that value contains only digits (0-9)
                if (!/^\d+$/.test(value)) {
                    return false;
                }

                // Check valid lengths: 8 (EAN-8), 12 (UPC-A), 13 (EAN-13), 14 (GTIN-14)
                const validLengths = [8, 12, 13, 14];
                if (!validLengths.includes(value.length)) {
                    return false;
                }

                // Validate checksum using modulo 10 algorithm
                return validateEanChecksum(value);
            },
            $t('Invalid EAN/GTIN. Must be 8, 12, 13, or 14 digits with valid check digit.')
        );

        /**
         * International phone format validator
         *
         * Validates:
         * - Must start with +
         * - Followed by 3-15 digits
         * - No spaces or special characters allowed
         */
        validator.addRule(
            'validate-international-phone',
            function (value) {
                // Allow empty values (use required-entry separately if needed)
                if (!value || value.trim() === '') {
                    return true;
                }

                // International phone format: + followed by 3-15 digits
                var pattern = /^\+[0-9]{3,15}$/;
                return pattern.test(value.trim());
            },
            $t('Please enter a valid international phone number (e.g., +48123456789). Must start with + followed by 3-15 digits.')
        );

        // Return the validator object to maintain the mixin chain
        return validator;
    };
});
