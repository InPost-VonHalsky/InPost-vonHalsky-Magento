define([
    'Magento_Ui/js/form/element/textarea',
    'mage/translate'
], function (Textarea, $t) {
    'use strict';

    return Textarea.extend({
        defaults: {
            elementTmpl: 'Inpost_VonHalsky/form/element/validation-errors'
        },

        /**
         * Initialize component
         */
        initialize: function () {
            this._super();
            return this;
        },

        /**
         * Get formatted validation errors
         */
        getFormattedErrors: function () {
            var value = this.value();

            if (!value) {
                return $t('No validation errors found.');
            }

            try {
                var errors = JSON.parse(value);
                return this.formatErrorsToHtml(errors);
            } catch (e) {
                return value;
            }
        },

        /**
         * Format validation errors to HTML - grouped by area
         */
        formatErrorsToHtml: function (errors) {
            var html = '<div class="inpost-validation-errors">';
            var groupedErrors = this.groupErrorsByArea(errors);

            if (Object.keys(groupedErrors).length === 0) {
                html += '<p>' + $t('No specific validation errors found.') + '</p>';
            } else {
                // Display each area with its messages
                for (var area in groupedErrors) {
                    if (groupedErrors.hasOwnProperty(area)) {
                        var messages = groupedErrors[area];
                        var formattedArea = this.formatAreaName(area);
                        
                        html += '<div class="error-area">';
                        html += '<h4 class="error-area-title">' + formattedArea + '</h4>';
                        html += '<ol class="error-list">';
                        
                        messages.forEach(function (message) {
                            html += '<li>' + message + '</li>';
                        });
                        
                        html += '</ol>';
                        html += '</div>';
                    }
                }
            }

            html += '</div>';
            return html;
        },

        /**
         * Group errors by area
         * Handles multiple JSON structures from InPost API
         */
        groupErrorsByArea: function (errors) {
            var grouped = {};

            if (Array.isArray(errors)) {
                // Handle array of error objects: [{area: 'general', message: '...'}, ...]
                errors.forEach(function (error) {
                    var parsedError = error;
                    
                    // If error is a string that looks like JSON, parse it
                    if (typeof error === 'string' && (error.trim().startsWith('{') || error.trim().startsWith('['))) {
                        try {
                            parsedError = JSON.parse(error);
                        } catch (e) {
                            // If parsing fails, treat as plain string
                            parsedError = error;
                        }
                    }
                    
                    if (typeof parsedError === 'object' && parsedError !== null) {
                        // Extract area and message from parsed object
                        var area = parsedError.area || parsedError.field || 'general';
                        var message = parsedError.validationMessage || 
                                    parsedError.message || 
                                    parsedError.error || 
                                    JSON.stringify(parsedError);
                        
                        if (!grouped[area]) {
                            grouped[area] = [];
                        }
                        grouped[area].push(message);
                    } else {
                        // Plain string errors go to 'general'
                        if (!grouped['general']) {
                            grouped['general'] = [];
                        }
                        grouped['general'].push(parsedError.toString());
                    }
                });
            } else if (typeof errors === 'object') {
                // Handle object with areas as keys: {general: ['msg1', 'msg2'], product_information: ['msg3']}
                for (var area in errors) {
                    if (errors.hasOwnProperty(area)) {
                        var messages = errors[area];
                        
                        if (Array.isArray(messages)) {
                            grouped[area] = messages;
                        } else if (typeof messages === 'string') {
                            grouped[area] = [messages];
                        } else {
                            grouped[area] = [JSON.stringify(messages)];
                        }
                    }
                }
            } else {
                // Fallback: single error string
                grouped['general'] = [errors.toString()];
            }

            return grouped;
        },

        /**
         * Format area name for display
         * Converts 'product_information' to 'Product Information'
         */
        formatAreaName: function (area) {
            // Replace underscores with spaces
            var formatted = area.replace(/_/g, ' ');
            
            // Capitalize first letter of each word
            formatted = formatted.replace(/\b\w/g, function (char) {
                return char.toUpperCase();
            });
            
            return formatted;
        },

        /**
         * Check if there are validation errors
         */
        hasErrors: function () {
            return this.value() && this.value().trim() !== '';
        },

        /**
         * Check if offer has been sent to InPost (has InPost Offer ID)
         */
        hasInpostOfferId: function () {
            var provider = this.source;
            if (provider && provider.data && provider.data.general) {
                return !!(provider.data.general.inpost_offer_id);
            }
            return false;
        },

        /**
         * Get current offer status
         * @returns {string} Offer status (DRAFT, SENT, PUBLISHED, etc.)
         */
        getOfferStatus: function () {
            var provider = this.source;
            if (provider && provider.data && provider.data.general) {
                return provider.data.general.status || '';
            }
            return '';
        }
    });
});