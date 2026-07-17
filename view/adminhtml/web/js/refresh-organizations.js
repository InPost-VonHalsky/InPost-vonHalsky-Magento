/**
 * Refresh Organizations Button Widget
 *
 * Handles AJAX request to refresh organization list from InPost API
 * and dynamically updates the organization dropdown in admin configuration
 */
define([
    'jquery',
    'Magento_Ui/js/modal/alert',
    'mage/translate',
    'domReady!'
], function ($, alert, $t) {
    'use strict';

    return function (config, element) {
        const $button = $(element);
        const $resultDiv = $('#' + config.resultContainerId);
        const $orgDropdown = $('#' + config.organizationDropdownId);

        /**
         * Display success message
         *
         * @param {string} message
         */
        function showSuccess(message) {
            $resultDiv.html(
                '<span class="message message-success">' +
                '<span>' + $.mage.__(message) + '</span>' +
                '</span>'
            );
        }

        /**
         * Display error message
         *
         * @param {string} message
         */
        function showError(message) {
            $resultDiv.html(
                '<span class="message message-error">' +
                '<span>' + $.mage.__(message) + '</span>' +
                '</span>'
            );
        }

        /**
         * Update organization dropdown with new options
         *
         * @param {Array} organizations
         */
        function updateOrganizationDropdown(organizations) {
            if (!$orgDropdown.length || !organizations) {
                return;
            }

            const currentValue = $orgDropdown.val();
            $orgDropdown.empty();

            // Add empty option
            $orgDropdown.append($('<option>', {
                value: '',
                text: $t('-- Please select organization --')
            }));

            // Add organization options
            $.each(organizations, function (index, org) {
                $orgDropdown.append($('<option>', {
                    value: org.id,
                    text: org.name,
                    selected: org.id === currentValue
                }));
            });

            // Ensure field is editable (un-inherit at store/website scope)
            const $inherit = $('#' + config.organizationDropdownId + '_inherit');
            if ($inherit.length && $inherit.is(':checked')) {
                $inherit.prop('checked', false).trigger('change');
            }
            $orgDropdown.prop('disabled', false).removeClass('disabled');

            // Trigger change event for observers
            $orgDropdown.trigger('change');
        }

        /**
         * Refresh organizations via AJAX
         */
        function refreshOrganizations() {
            const originalLabel = $button.find('span').text();

            // Disable button and show loading state
            $button.prop('disabled', true)
                   .addClass('disabled');
            $button.find('span').text(config.loadingLabel);
            $resultDiv.empty();

            $.ajax({
                url: config.url,
                type: 'POST',
                dataType: 'json',
                showLoader: true,
                data: {
                    form_key: window.FORM_KEY
                }
            })
            .done(function (response) {
                if (response.success) {
                    showSuccess(response.message || $t('Organizations refreshed successfully'));

                    // Update dropdown if organizations data is returned
                    if (response.organizations) {
                        updateOrganizationDropdown(response.organizations);
                    }
                } else {
                    showError(response.message || $t('Failed to refresh organizations'));
                }
            })
            .fail(function (jqXHR, textStatus, errorThrown) {
                let errorMessage = $t('Request failed');

                if (jqXHR.status) {
                    errorMessage = $t('HTTP %1: %2').replace('%1', jqXHR.status).replace('%2', errorThrown);
                }

                if (jqXHR.responseJSON && jqXHR.responseJSON.message) {
                    errorMessage = jqXHR.responseJSON.message;
                }

                showError(errorMessage);

                // Log error for debugging
                console.error('Refresh organizations error:', {
                    status: jqXHR.status,
                    statusText: textStatus,
                    error: errorThrown,
                    response: jqXHR.responseJSON
                });
            })
            .always(function () {
                // Re-enable button and restore label
                $button.prop('disabled', false)
                       .removeClass('disabled');
                $button.find('span').text(originalLabel);
            });
        }

        // Bind click event
        $button.on('click', refreshOrganizations);
    };
});
