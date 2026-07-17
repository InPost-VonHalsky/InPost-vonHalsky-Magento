/**
 * EAN/GTIN format and checksum validator.
 *
 * Validates length (8, 12, 13, 14), digits only, and the modulo-10 check digit.
 *
 * Emptiness is intentionally treated as valid here — whether the EAN is
 * required is decided by the 'required-entry' rule, which the EAN form element
 * (Inpost_VonHalsky/js/form/element/ean) toggles based on Brand +
 * Manufacturer Product Number. Keeping the two concerns separate is what makes
 * the conditional requirement work: this rule only checks format.
 *
 * The rule is registered both with jQuery validate (classic DOM validation)
 * and with the Magento UI validator (component-level validation), so it runs
 * on the offer form regardless of which path triggers validation.
 *
 * @author VonHalsky
 */
define([
    'jquery',
    'Magento_Ui/js/lib/validation/validator',
    'jquery/validate',
    'mage/translate'
], function ($, uiValidator) {
    'use strict';

    /**
     * Validate EAN/GTIN checksum using the modulo 10 algorithm.
     *
     * @param {String} ean - The EAN/GTIN code to validate
     * @returns {Boolean} True if the check digit is valid
     */
    function validateEanChecksum(ean) {
        var digits = ean.split('').map(Number),
            checkDigit = digits.pop(),
            sum = 0,
            multiplier = 3,
            i;

        for (i = digits.length - 1; i >= 0; i--) {
            sum += digits[i] * multiplier;
            multiplier = multiplier === 1 ? 3 : 1;
        }

        return (10 - (sum % 10)) % 10 === checkDigit;
    }

    /**
     * Format/checksum check. Empty is valid (handled by required-entry).
     *
     * @param {String} value
     * @returns {Boolean}
     */
    function eanFormatHandler(value) {
        if (!value || String(value).trim() === '') {
            return true;
        }

        value = String(value).trim();

        if (!/^\d+$/.test(value)) {
            return false;
        }

        if ([8, 12, 13, 14].indexOf(value.length) === -1) {
            return false;
        }

        return validateEanChecksum(value);
    }

    var message = $.mage.__('Invalid EAN/GTIN. Must be 8, 12, 13, or 14 digits (EAN-8/UPC-A/EAN-13/GTIN-14) with valid check digit.');

    // Classic DOM validation (mage/validation)
    $.validator.addMethod('validate-ean-format', eanFormatHandler, message);

    // Magento UI component validation
    uiValidator.addRule('validate-ean-format', eanFormatHandler, message);
});
