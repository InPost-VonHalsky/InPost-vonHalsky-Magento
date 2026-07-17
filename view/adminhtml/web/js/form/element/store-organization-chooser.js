define([
    'jquery',
    'Magento_Ui/js/form/element/select',
    'uiRegistry',
    'mage/translate'
], function ($, Select, registry, $t) {
    'use strict';

    return Select.extend({
        defaults: {
            storeOrganizationsUrl: '',
            imports: {
                productId: '${ $.provider }:data.product_id',
                entityId: '${ $.provider }:data.general.entity_id'
            },
            listens: {
                productId: 'onProductIdChange'
            }
        },

        /**
         * Component initialization
         * In edit mode: field disabled, options pre-loaded via metadata
         * In new mode: options loaded dynamically via AJAX when product selected
         */
        initialize: function () {
            this._super();

            // Check edit mode with delay (same pattern as category-selector.js)
            this.checkEditMode();

            return this;
        },

        /**
         * Check if in edit mode and disable field
         * Uses setTimeout to ensure entityId import has completed (same as category-selector.js)
         */
        checkEditMode: function () {
            var self = this;

            setTimeout(function() {
                if (self.entityId && self.entityId > 0) {
                    // Disable field in edit mode (options already pre-loaded via metadata)
                    self.disabled(true);
                    // Disable required validation — value is already persisted in DB,
                    // re-validating a locked field would block subsequent saves (GOKINT-776)
                    self.required(false);
                }
            }, 500);
        },

        /**
         * Handle product ID change
         * Only loads options in new mode (when entityId doesn't exist)
         */
        onProductIdChange: function (productId) {
            // Only react to changes in new mode
            if (this.entityId) {
                return; // Edit mode - do nothing, field is disabled
            }

            // Race-proof guard: the entityId import above may not have resolved yet
            // (imports have no ordering guarantee — hence the setTimeout in checkEditMode).
            // Read the persisted value straight from the provider: in edit mode getData()
            // sets data.general.store_organization, so if it's present we must NOT reload
            // options (reloading loses the value in multistore, where auto-select is skipped).
            // Same pattern as category-selector.js (GOKINT-776 follow-up).
            var provider = registry.get(this.provider),
                savedValue = provider && provider.data && provider.data.general
                    && provider.data.general.store_organization;

            if (savedValue && savedValue !== '') {
                return;
            }

            if (productId && productId !== '') {
                this.loadOptions(productId);
            } else {
                // No product selected
                this.setOptions([{
                    value: '',
                    label: $t('-- Select a product first --')
                }]);
                this.value('');
                this.disabled(true);
            }
        },

        /**
         * Load store-organization combinations via AJAX
         * Only used in new offer mode
         */
        loadOptions: function (productId) {
            var self = this;

            self.disabled(true); // Disable while loading

            $.ajax({
                url: this.storeOrganizationsUrl,
                type: 'POST',
                data: {
                    product_id: productId,
                    form_key: window.FORM_KEY
                },
                showLoader: true,
                success: function (response) {
                    if (response && response.success && response.options) {
                        var options = [{
                            value: '',
                            label: $t('-- Please select store and organization --')
                        }];

                        // Add fetched options
                        response.options.forEach(function(option) {
                            options.push({
                                value: option.value,
                                label: option.label
                            });
                        });

                        self.setOptions(options);
                        self.disabled(false);

                        // Auto-select if only one option available (besides empty),
                        // but never overwrite a value the user/DB already set.
                        if (options.length === 2 && !self.value()) {
                            self.value(options[1].value);
                        }
                    } else {
                        var message = response && response.message
                            ? response.message
                            : $t('No store-organization combinations available');

                        self.setOptions([{
                            value: '',
                            label: message
                        }]);
                        self.value('');
                        self.disabled(true);
                    }
                },
                error: function (xhr, status, error) {
                    console.error('Error loading store-organization combinations:', error);

                    self.setOptions([{
                        value: '',
                        label: $t('Error loading options')
                    }]);
                    self.value('');
                    self.disabled(true);
                }
            });
        }
    });
});