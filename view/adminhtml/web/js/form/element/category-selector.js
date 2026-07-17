/**
 * Category Selector UI Component
 *
 * Extends Magento's select component to handle InPost category selection.
 * - Loads category options after product is selected (like Store & Organization)
 * - Becomes readonly in edit mode (category cannot be changed after offer creation)
 * - Does NOT trigger dynamic attribute reloading (attributes load via their own imports)
 *
 * @module Inpost_VonHalsky/js/form/element/category-selector
 */
define([
    'Magento_Ui/js/form/element/select',
    'uiRegistry',
    'jquery',
    'mage/translate',
    'underscore'
], function (Select, registry, $, $t, _) {
    'use strict';

    return Select.extend({
        defaults: {
            // Configuration
            categoryOptionsUrl: null, // AJAX endpoint for loading category options
            productId: null,
            entityId: null, // Offer entity ID (exists in edit mode)

            // State
            isLoadingOptions: false,
            initialLoadComplete: false,

            listens: {
                'productId': 'onProductIdChange'
            },

            imports: {
                productId: '${ $.provider }:data.general.product_id',
                entityId: '${ $.provider }:data.general.entity_id',
                currentCategoryValue: '${ $.provider }:data.general.inpost_category_id',
                currentCategoryLabel: '${ $.provider }:data.general.inpost_category_label'
            },

            tracks: {
                isLoadingOptions: true
            }
        },

        /**
         * Initialize component
         */
        initialize: function () {
            this._super();

            // Check edit mode and update field display if necessary
            this.checkEditMode();

            return this;
        },

        /**
         * Initialize observable properties
         */
        initObservable: function () {
            this._super();

            this.observe([
                'isLoadingOptions'
            ]);

            return this;
        },

        /**
         * Check if in edit mode and update field display
         * In edit mode (entityId exists), show category name and disable field
         */
        checkEditMode: function () {
            var self = this;

            setTimeout(function() {
                if (self.entityId && self.entityId > 0) {
                    // Disable the field (category cannot be changed)
                    self.disabled(true);

                    // Set options array so select can display label instead of raw ID
                    if (self.currentCategoryValue && self.currentCategoryLabel) {
                        self.setOptions([{
                            value: String(self.currentCategoryValue),
                            label: self.currentCategoryLabel
                        }]);

                        // Then set value
                        self.value(String(self.currentCategoryValue));
                    }
                }
            }, 500);
        },

        /**
         * Handle product ID change - load categories for selected product
         * This method is called via imports when product_id changes
         *
         * @param {Number} productId - New product ID
         */
        onProductIdChange: function (productId) {
            // Only load if we have a URL configured
            if (!this.categoryOptionsUrl) {
                return;
            }

            // Clear options and value if no product selected
            if (!productId || productId === '') {
                this.setOptions([{
                    value: '',
                    label: $t('-- Select a product first --')
                }]);
                this.value('');
                this.initialLoadComplete = true;
                return;
            }

            // In edit mode, don't reload (already loaded via checkEditMode)
            if (this.entityId && this.entityId > 0) {
                return;
            }

            // If there's already a value (from saved data), don't auto-load (preserve saved value)
            // Check provider data directly as it's available before component value is bound
            var provider = registry.get(this.provider);
            var savedCategoryValue = provider && provider.data && provider.data.general && provider.data.general.category_mapping_id;

            if (savedCategoryValue && savedCategoryValue !== '') {
                return;
            }

            // Prevent duplicate loading on initialization
            if (this.initialLoadComplete) {
                // Allow subsequent changes
                this.loadCategoryOptions(productId);
            } else {
                // First load
                this.initialLoadComplete = true;
                this.loadCategoryOptions(productId);
            }
        },

        /**
         * Load category options for product in new offer mode
         *
         * @param {Number} productId
         */
        loadCategoryOptions: function (productId) {
            if (!this.categoryOptionsUrl) {
                console.warn('CategorySelector: categoryOptionsUrl not configured');
                return;
            }

            this.isLoadingOptions(true);

            $.ajax({
                url: this.categoryOptionsUrl,
                type: 'GET',
                data: {
                    product_id: productId,
                    offer_product_id: 0 // New offer mode
                },
                dataType: 'json'
            }).done(_.bind(function (response) {
                if (response.success && response.categories) {
                    this.populateCategoryOptions(
                        response.categories,
                        response.auto_select,
                        response.has_multiple
                    );
                } else {
                    console.warn('CategorySelector: No categories returned', response.message);
                    this.setOptions([{
                        value: '',
                        label: $t('-- No categories available --')
                    }]);
                    this.value('');
                }
            }, this)).fail(_.bind(function (xhr, status, error) {
                console.error('CategorySelector: Failed to load category options', {
                    status: status,
                    error: error
                });
                this.setOptions([{
                    value: '',
                    label: $t('-- Failed to load categories --')
                }]);
                this.value('');
            }, this)).always(_.bind(function () {
                this.isLoadingOptions(false);
            }, this));
        },

        /**
         * Populate category dropdown with loaded options
         *
         * @param {Array} categories - Category options [{value, label}]
         * @param {String} autoSelect - Category ID to auto-select (optional)
         * @param {Boolean} hasMultiple - Whether product has multiple categories (optional)
         */
        populateCategoryOptions: function (categories, autoSelect, hasMultiple) {
            // Set the options in the dropdown
            this.setOptions(categories);

            // Auto-select first category if provided and no current value
            // Don't auto-select in edit mode - preserve database value
            if (autoSelect && !this.value() && !(this.entityId && this.entityId > 0)) {
                this.value(String(autoSelect));

                // Show warning if multiple categories available
                if (hasMultiple) {
                    console.warn('[CategorySelector] Multiple categories available, auto-selected:', autoSelect);
                }
            }

            // Note: Dynamic attributes component will handle attribute loading
            // via its own imports watching the category value change (currentMappingId)
            // No manual attribute reload needed!
        }
    });
});