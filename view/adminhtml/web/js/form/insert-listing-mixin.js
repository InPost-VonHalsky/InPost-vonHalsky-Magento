define([
    'jquery',
    'uiRegistry'
], function ($, registry) {
    'use strict';

    return function (Component) {
        return Component.extend({
            /**
             * Custom save method called by Done button
             * This handles the selected products from the grid
             */
            save: function () {
                // Get selected products from the selections provider
                var selectionsProvider = registry.get(this.selectionsProvider);

                if (!selectionsProvider) {
                    alert('Error: Could not access product selections');
                    return this;
                }

                var selections = selectionsProvider.getSelections();

                if (selections && selections.selected.length > 1) {
                    alert('Please select one product');
                    return this;
                }
                if (selections && selections.selected.length > 0) {
                    // Take the first selected product (or handle multiple if needed)
                    var selectedProductId = selections.selected[0];

                    // Get product data from the grid rows
                    var productData = this.getProductDataById(selectedProductId);

                    if (productData) {
                        window.productChooser.value(productData['id']);

                        // Close modal after successful selection
                        this.closeModal();
                    }
                } else {
                    // You could show a message to user here
                    alert('Please select a product first');
                }

                return this;
            },

            /**
             * Get product data by ID from the grid rows
             */
            getProductDataById: function (productId) {
                var externalProvider = registry.get(this.externalProvider);
                if (externalProvider && externalProvider.data && externalProvider.data.items) {
                    var items = externalProvider.data.items;
                    for (var i = 0; i < items.length; i++) {
                        if (items[i].entity_id == productId) {
                            return {
                                id: items[i].entity_id,
                                name: items[i].product_name,
                                sku: items[i].sku,
                                edit_url: items[i].edit_url
                            };
                        }
                    }
                }
                return null;
            },

            /**
             * Close the modal
             */
            closeModal: function () {
                var cancelButton = $('[data-role="closeBtn"]');
                if (cancelButton.length > 0) {
                    cancelButton.trigger('click');
                }
            }
        });
    };
});
