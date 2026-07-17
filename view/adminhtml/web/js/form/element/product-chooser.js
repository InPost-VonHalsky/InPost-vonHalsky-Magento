define([
    'jquery',
    'Magento_Ui/js/form/element/abstract',
    'Magento_Ui/js/modal/modal',
    'ko',
    'mage/apply/main',
    'mage/translate'
], function ($, Abstract, modal, ko, mage, $t) {
    'use strict';

    return Abstract.extend({
        defaults: {
            template: 'Inpost_VonHalsky/form/element/product-chooser',
            modalSelector: '.inpost-product-chooser-modal',
            productDataUrl: '',
            muiUrl: '',
            checkHintsUrl: '',
            createMappingUrl: '',
            listens: {
                value: 'onValueChange'
            }
        },

        /**
         * Initialization
         */
        initialize: function () {
            this._super();

            // Define live observables for basic info
            this.productName = ko.observable('');
            this.productSku = ko.observable('');
            this.productEditUrl = ko.observable('');

            // Define observables for extended product data
            this.productDescription = ko.observable('');
            this.productShortDescription = ko.observable('');
            this.productBrand = ko.observable('');
            this.productModel = ko.observable('');
            this.productEan = ko.observable('');
            this.productStock = ko.observable(null);
            this.productPrice = ko.observable(null);

            // Define observables for InPost data
            this.productInpostAttributes = ko.observableArray([]);
            this.productInpostCategories = ko.observableArray([]);

            // Define observable for InPost Product Data section collapse state
            // Default: open for new offers (no entity_id), closed for saved offers (has entity_id)
            var hasEntityId = this.source && this.source.data && this.source.data.general && this.source.data.general.entity_id;
            this.isInpostSectionOpen = ko.observable(!hasEntityId);

            // Define observable for main product image
            this.productMainImage = ko.observable('');

            // Hints / category-mapping suggestion observables
            this.hintSuggestions = ko.observableArray([]);
            this.isLoadingHints = ko.observable(false);
            this.isCreatingMapping = ko.observable(false);
            this.hintErrorMessage = ko.observable('');
            this.hasMappings = ko.observable(true);

            // Expose this component globally so rowClickCallback can call it
            window.productChooser = this;

            // Check if product data was pre-loaded by the data provider
            this.loadPreloadedProductData();

            return this;
        },

        /**
         * Toggle the InPost Product Data section
         */
        toggleInpostSection: function () {
            this.isInpostSectionOpen(!this.isInpostSectionOpen());
        },

        /**
         * Load product data if it was pre-loaded by the data provider
         */
        loadPreloadedProductData: function () {
            var self = this;

            setTimeout(function() {
                if (self.source && self.source.data && self.source.data.general && self.source.data.general.product_data) {
                    self.selectProductData(self.source.data.general.product_data);
                }
            }, 100);
        },

        /**
         * Save selected product details into value + observables
         */
        selectProductData: function (data) {
            // Update component value
            this.value(data.id);

            // CRITICAL: Update provider data structure to trigger listeners in other components
            if (this.source && this.source.set) {
                this.source.set('data.product_id', data.id);
            } else {
                console.warn('Product Chooser: Source or source.set not available');
            }

            // Trigger custom event as fallback for component communication
            this.bubble('productSelected', data.id);

            // Update basic observables
            this.productName(data.name || '');
            this.productSku(data.sku || '');
            this.productEditUrl(data.edit_url || '');

            // Update extended product data observables
            this.productDescription(data.description || '');
            this.productShortDescription(data.short_description || '');
            this.productBrand(data.brand || '');
            this.productModel(data.model || '');
            this.productEan(data.ean || '');
            this.productStock(data.stock || null);
            this.productPrice(data.price || null);

            // Update product image
            this.productMainImage(data.images?.main || '');

            // Update InPost data observables
            this.productInpostAttributes(data.inpost_attributes || []);
            this.productInpostCategories(data.inpost_categories || []);

            // Check hints if no category mapping exists yet
            this.checkHintsForProduct(data.id);
        },

        /**
         * Fetch hint suggestions when the product has no InPost category mapping.
         * Resets state on each call so switching products always gets a fresh result.
         *
         * @param {Number|String} productId
         */
        checkHintsForProduct: function (productId) {
            if (!this.checkHintsUrl || !productId) {
                return;
            }

            // Reset state
            this.hintSuggestions([]);
            this.hintErrorMessage('');
            this.hasMappings(true);
            this.isCreatingMapping(false);

            var self = this;
            this.isLoadingHints(true);

            $.ajax({
                url: this.checkHintsUrl,
                type: 'GET',
                dataType: 'json',
                data: { product_id: productId }
            }).done(function (response) {
                if (!response || !response.success) {
                    self.hintErrorMessage((response && response.message) || $t('Could not load InPost catalog suggestions.'));
                    return;
                }

                self.hasMappings(response.has_mappings === true);

                if (!response.has_mappings) {
                    self.hintSuggestions(response.hints || []);
                }
            }).fail(function () {
                self.hintErrorMessage($t('Could not load InPost catalog suggestions.'));
            }).always(function () {
                self.isLoadingHints(false);
            });
        },

        /**
         * Create a category link from a selected hint suggestion.
         * After success, reloads product data so the category-selector refreshes.
         *
         * @param {Object} hint  - one entry from hintSuggestions
         */
        createMappingFromHint: function (hint) {
            if (this.isCreatingMapping() || !hint || !hint.category_id) {
                return;
            }

            var productId = this.value();
            if (!productId) {
                return;
            }

            var self = this;
            this.hintErrorMessage('');
            this.isCreatingMapping(true);

            $.ajax({
                url: this.createMappingUrl,
                type: 'POST',
                dataType: 'json',
                data: {
                    product_id: productId,
                    inpost_category_id: hint.category_id,
                    form_key: window.FORM_KEY
                }
            }).done(function (response) {
                if (response && response.success) {
                    // Reload product data — the server now has a fresh mapping.
                    // Resetting product_id in the provider re-triggers category-selector.
                    self.loadProductDetails(productId, true);
                } else {
                    self.hintErrorMessage((response && response.message) || $t('Could not create category mapping.'));
                    self.isCreatingMapping(false);
                }
            }).fail(function () {
                self.hintErrorMessage($t('Could not create category mapping.'));
                self.isCreatingMapping(false);
            });
        },

        /**
         * Handle value change -> load product details
         */
        onValueChange: function (newValue) {
            if (newValue && newValue !== '') {
                var hasPreloadedData = this.source && this.source.data && this.source.data.general && this.source.data.general.product_data;

                if (!hasPreloadedData) {
                    this.loadProductDetails(newValue);
                }
            }
        },

        /**
         * AJAX: load product details by ID.
         *
         * @param {Number|String} productId
         * @param {Boolean} [afterMapping] - when true, re-triggers category-selector after load
         */
        loadProductDetails: function (productId, afterMapping) {
            var self = this;
            $.ajax({
                url: this.productDataUrl,
                type: 'POST',
                data: {
                    id: productId,
                    form_key: window.FORM_KEY
                },
                success: function (res) {
                    if (res && res.success && res.data) {
                        self.selectProductData(res.data);

                        if (afterMapping && self.source && self.source.set) {
                            // Bounce the product_id the category-selector actually listens on.
                            // category-selector imports data.general.product_id (NOT the top-level
                            // data.product_id used for the store-organization signal), so bouncing
                            // data.product_id never reached it — leaving "InPost Category" empty
                            // until a manual page reload + product reselect. Bouncing
                            // data.general.product_id re-runs its options AJAX and picks up the
                            // freshly created mapping, mirroring a manual product reselect.
                            self.source.set('data.general.product_id', null);
                            setTimeout(function () {
                                self.source.set('data.general.product_id', productId);
                            }, 50);
                        }
                    }
                },
                error: function (xhr, status, error) {
                    console.error('Error loading product data:', error);
                }
            });
        }
    });
});
