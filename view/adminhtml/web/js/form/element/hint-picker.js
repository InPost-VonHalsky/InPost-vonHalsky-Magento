/**
 * Hint picker (productization, GOKINT-787 Etap 2).
 *
 * Modal content component for the offer edit form. Loads InPost catalog matches
 * for the current offer (by EAN, fallback by name) and lets the merchant apply one.
 * Applying is done server-side (ApplyProductHint) and the form is reloaded so the
 * product fields and dynamic category attributes render with the applied values.
 *
 * @module Inpost_VonHalsky/js/form/element/hint-picker
 */
define([
    'jquery',
    'uiComponent',
    'uiRegistry',
    'ko',
    'mage/translate'
], function ($, Component, registry, ko, $t) {
    'use strict';

    return Component.extend({
        defaults: {
            template: 'Inpost_VonHalsky/form/element/hint-picker',
            getProductHintsUrl: '',
            applyProductHintUrl: '',
            offerId: null
        },

        /**
         * Set up observables used by the template.
         */
        initObservable: function () {
            this._super();

            this.hints = ko.observableArray([]);
            this.isLoading = ko.observable(false);
            this.isApplying = ko.observable(false);
            this.hasSearched = ko.observable(false);
            this.errorMessage = ko.observable('');

            return this;
        },

        /**
         * Read the live value of a sibling product field (e.g. product_ean,
         * product_name) from the form — even before the offer is saved.
         *
         * The fields live in the product_information fieldset; this component sits
         * in a modal inside that same fieldset, so the fieldset name is derived from
         * this component's own name.
         *
         * @param {String} fieldName
         * @return {String|null}
         */
        getProductFieldValue: function (fieldName) {
            if (!this.name || this.name.indexOf('.apply_hint_modal') === -1) {
                return null;
            }

            var fieldsetName = this.name.split('.apply_hint_modal')[0],
                field = registry.get(fieldsetName + '.' + fieldName),
                value;

            if (field && typeof field.value === 'function') {
                value = field.value();
                if (value !== undefined && value !== null && String(value).trim() !== '') {
                    return String(value).trim();
                }
            }

            return null;
        },

        /**
         * Build the EAN/name search payload from the current form values.
         *
         * @return {Object}
         */
        buildSearchParams: function () {
            var params = {},
                ean = this.getProductFieldValue('product_ean'),
                name = this.getProductFieldValue('product_name');

            if (ean) {
                params.ean = ean;
            }
            if (name) {
                params.name = name;
            }

            return params;
        },

        /**
         * Fetch catalog candidates. Triggered by the toolbar button after openModal.
         */
        loadHints: function () {
            var self = this;

            if (!this.offerId) {
                this.hints([]);
                this.errorMessage($t('Save the offer first to search the InPost catalog.'));
                this.hasSearched(true);
                return;
            }

            this.errorMessage('');
            this.hints([]);
            this.hasSearched(false);
            this.isLoading(true);

            $.ajax({
                url: this.getProductHintsUrl,
                type: 'GET',
                dataType: 'json',
                data: $.extend({ offer_id: this.offerId }, this.buildSearchParams())
            }).done(function (response) {
                if (response && response.success) {
                    self.hints(response.hints || []);
                } else {
                    self.errorMessage((response && response.message) || $t('Could not load catalog matches.'));
                }
            }).fail(function () {
                self.errorMessage($t('Could not load catalog matches.'));
            }).always(function () {
                self.hasSearched(true);
                self.isLoading(false);
            });
        },

        /**
         * Apply the chosen candidate server-side, then reload the form.
         *
         * @param {Object} hint
         */
        applyHint: function (hint) {
            var self = this;

            if (this.isApplying() || !hint || !hint.product_id) {
                return;
            }

            this.errorMessage('');
            this.isApplying(true);

            $.ajax({
                url: this.applyProductHintUrl,
                type: 'POST',
                dataType: 'json',
                data: $.extend({
                    offer_id: this.offerId,
                    hint_product_id: hint.product_id,
                    form_key: window.FORM_KEY
                }, this.buildSearchParams())
            }).done(function (response) {
                if (response && response.success) {
                    window.location.reload();
                } else {
                    self.errorMessage((response && response.message) || $t('Could not apply the selected match.'));
                    self.isApplying(false);
                }
            }).fail(function () {
                self.errorMessage($t('Could not apply the selected match.'));
                self.isApplying(false);
            });
        }
    });
});
