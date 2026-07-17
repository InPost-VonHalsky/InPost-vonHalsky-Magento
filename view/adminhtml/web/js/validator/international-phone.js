define([
    'jquery',
    'jquery/validate',
    'mage/translate'
], function ($, $t) {
    'use strict';

    $.validator.addMethod(
        'validate-international-phone',
        function (value, element) {
            // Allow empty values (use required-entry separately if needed)
            if (!value || value.trim() === '') {
                return true;
            }

            // International phone format: + followed by 3-15 digits
            var pattern = /^\+[0-9]{3,15}$/;
            return pattern.test(value.trim());
        },
        $.mage.__('Please enter a valid international phone number (e.g., +48123456789). Must start with + followed by 3-15 digits.')
    );
});
