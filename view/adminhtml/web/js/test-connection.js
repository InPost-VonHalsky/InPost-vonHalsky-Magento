/**
 * Test Connection Button Widget
 *
 * Handles AJAX request to test InPost API connection
 * with safe DOM manipulation and proper error handling
 */
define([
    'jquery',
    'mage/translate',
    'domReady!'
], function ($, $t) {
    'use strict';

    return function (config, element) {
        const $button = $(element);
        const $resultContainer = $('#' + config.resultContainerId);

        /**
         * Create result message element safely
         *
         * @param {string} type - success, error, or loading
         * @param {string} title
         * @param {string} message
         * @param {string|null} tokenPreview
         * @return {jQuery}
         */
        function createResultMessage(type, title, message, tokenPreview) {
            const $wrapper = $('<div>').addClass('result-message').addClass(type);

            // Title
            $wrapper.append(
                $('<strong>').text(title)
            );

            // Message
            if (message) {
                $wrapper.append(
                    $('<p>').text(message)
                );
            }

            // Token preview (only for success)
            if (tokenPreview) {
                $wrapper.append(
                    $('<small>').text($t('Token preview: ') + tokenPreview)
                );
            }

            return $wrapper;
        }

        /**
         * Display success message
         *
         * @param {Object} response
         */
        function showSuccess(response) {
            const $message = createResultMessage(
                'success',
                $t('✓ Success!'),
                response.message || $t('Connection successful'),
                response.token_preview || null
            );

            $resultContainer
                .removeClass('loading')
                .addClass('visible')
                .empty()
                .append($message);
        }

        /**
         * Display error message
         *
         * @param {string} message
         */
        function showError(message) {
            const $message = createResultMessage(
                'error',
                $t('✗ Failed'),
                message,
                null
            );

            $resultContainer
                .removeClass('loading')
                .addClass('visible')
                .empty()
                .append($message);
        }

        /**
         * Display loading message
         */
        function showLoading() {
            const $message = createResultMessage(
                'loading',
                '',
                $t('Testing connection to VonHalsky...'),
                null
            );

            $resultContainer
                .addClass('loading visible')
                .empty()
                .append($message);
        }

        /**
         * Get specific error message based on HTTP status
         *
         * @param {number} status
         * @return {string}
         */
        function getStatusErrorMessage(status) {
            switch (status) {
                case 401:
                    return $t('Authentication failed - please check your credentials');
                case 403:
                    return $t('Permission denied - insufficient access rights');
                case 404:
                    return $t('Endpoint not found - please check configuration');
                case 500:
                    return $t('Server error - please try again later');
                case 503:
                    return $t('Service unavailable - InPost API may be down');
                default:
                    return $t('Request failed with status %1').replace('%1', status);
            }
        }

        /**
         * Test connection via AJAX
         */
        function testConnection() {
            const originalLabel = $button.find('span').text();

            // Disable button and show loading state
            $button.prop('disabled', true).addClass('disabled');
            $button.find('span').text(config.loadingLabel || $t('Testing...'));

            showLoading();

            $.ajax({
                url: config.endpoint,
                type: 'GET',
                dataType: 'json',
                showLoader: true,
                data: {
                    form_key: window.FORM_KEY
                }
            })
            .done(function (response) {
                if (response.success) {
                    showSuccess(response);
                } else {
                    showError(response.message || $t('Connection test failed'));
                }
            })
            .fail(function (jqXHR, textStatus, errorThrown) {
                let errorMessage;

                if (jqXHR.status) {
                    errorMessage = getStatusErrorMessage(jqXHR.status);
                } else if (textStatus === 'timeout') {
                    errorMessage = $t('Connection timeout - please check your network');
                } else {
                    errorMessage = $t('Network error occurred');
                }

                // If response has JSON error message, use that
                if (jqXHR.responseJSON && jqXHR.responseJSON.message) {
                    errorMessage = jqXHR.responseJSON.message;
                }

                showError(errorMessage);

                // Log error for debugging
                console.error('InPost test connection error:', {
                    status: jqXHR.status,
                    statusText: textStatus,
                    error: errorThrown,
                    response: jqXHR.responseJSON
                });
            })
            .always(function () {
                // Re-enable button and restore label
                $button.prop('disabled', false).removeClass('disabled');
                $button.find('span').text(originalLabel);
            });
        }

        // Bind click event
        $button.on('click', testConnection);
    };
});
