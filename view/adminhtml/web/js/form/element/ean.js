/**
 * EAN form element with a conditional "required" state.
 *
 * VonHalsky accepts two product identification paths: an EAN, or the pair
 * Brand + Manufacturer Product Number. This element keeps the EAN required
 * only while that alternative is not fully provided, by toggling the
 * 'required-entry' rule reactively as the sibling fields change.
 *
 * Why a component and not a validation rule: Magento UI rule handlers are
 * called as handler(value, params, additionalParams) — they have no access
 * to other fields (see Magento_Ui/js/lib/validation/validator). Cross-field
 * logic therefore belongs in the component, which reads sibling values through
 * the native imports/listens binding.
 *
 * @author VonHalsky
 */
define([
    'Magento_Ui/js/form/element/abstract',
    'mage/translate'
], function (Abstract, $t) {
    'use strict';

    return Abstract.extend({
        defaults: {
            brandValue: '',
            mpnValue: '',
            imports: {
                brandValue: '${ $.parentName }.product_brand:value',
                mpnValue: '${ $.parentName }.product_dimension_manufacturer_product_number:value'
            },
            listens: {
                brandValue: 'toggleRequired',
                mpnValue: 'toggleRequired'
            }
        },

        /**
         * Make the imported sibling values observable so listens can react.
         *
         * @returns {Object} chainable
         */
        initObservable: function () {
            return this._super().observe(['brandValue', 'mpnValue']);
        },

        /**
         * Apply the initial required state once imports are wired.
         *
         * @returns {Object} chainable
         */
        initialize: function () {
            this._super();
            this.toggleRequired();

            return this;
        },

        /**
         * EAN is required only when Brand + Manufacturer Product Number
         * are not both filled in.
         *
         * @returns {Object} chainable
         */
        toggleRequired: function () {
            var hasAlternative = String(this.brandValue() || '').trim() !== '' &&
                                 String(this.mpnValue() || '').trim() !== '';

            this.validation = this.validation || {};

            if (hasAlternative) {
                this.validation['required-entry'] = false;
                this.required(false);
                // Clear a stale "required" error the moment the alternative is provided
                this.error(false);
            } else {
                // Object form carries a custom message (Magento_Ui/js/lib/validation/validator)
                this.validation['required-entry'] = {
                    message: $t('Fill in EAN or provide both Brand and Manufacturer Product Number.')
                };
                this.required(true);
            }

            return this;
        }
    });
});
