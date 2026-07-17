/**
 * OAuth Connect Button Widget
 *
 * Handles OAuth authentication flow via popup window
 * with secure postMessage communication and origin validation
 */
define([
    'jquery',
    'mage/translate',
    'domReady!'
], function ($, $t) {
    'use strict';

    return function (config, element) {
        const $button = $(element);
        const $resultDiv = $('#' + config.resultContainerId);
        let authPopup = null;
        let messageTimeout = null;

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
         * Handle postMessage from OAuth popup
         * CRITICAL: Validates message origin for security
         *
         * @param {MessageEvent} event
         */
        function handleAuthMessage(event) {
            // CRITICAL SECURITY: Validate origin first
            if (config.expectedOrigin && event.origin !== config.expectedOrigin) {
                console.warn('InPost OAuth: Rejected postMessage from unexpected origin:', event.origin, 'Expected:', config.expectedOrigin);
                return;
            }

            // Validate message format
            if (!event.data ||
                typeof event.data.type !== 'string' ||
                event.data.type.indexOf('inpost_oauth_') !== 0) {
                return;
            }

            // Clear timeout
            if (messageTimeout) {
                clearTimeout(messageTimeout);
                messageTimeout = null;
            }

            // Handle success/error
            if (event.data.type === 'inpost_oauth_success') {
                showSuccess($t('Connection successful!'));

                // Reload config section to show updated connection status
                if (config.reloadOnSuccess) {
                    setTimeout(function() {
                        location.reload();
                    }, 1500);
                }
            } else if (event.data.type === 'inpost_oauth_error') {
                let errorMsg = event.data.error || $t('Unknown error');
                if (event.data.description) {
                    errorMsg += ' - ' + event.data.description;
                }
                showError($t('Connection failed: %1').replace('%1', errorMsg));
            }

            // Cleanup
            window.removeEventListener('message', handleAuthMessage);
            if (authPopup && !authPopup.closed) {
                authPopup.close();
            }
            authPopup = null;
        }

        /**
         * Open OAuth popup window
         */
        function openAuthPopup() {
            const originalLabel = $button.find('span').text();

            // Disable button and show loading state
            $button.prop('disabled', true).addClass('disabled');
            $button.find('span').text(config.loadingLabel);
            $resultDiv.empty();

            $.ajax({
                url: config.authUrl,
                type: 'POST',
                dataType: 'json',
                showLoader: true,
                data: {
                    form_key: window.FORM_KEY
                }
            })
            .done(function (response) {
                if (!response.success || !response.auth_url) {
                    const reason = response.error || response.message || $t('Unknown error');
                    showError($t('Failed to get authorization URL: %1').replace('%1', reason));
                    return;
                }

                // Calculate responsive popup dimensions
                const popupWidth = Math.min(800, window.innerWidth * 0.8);
                const popupHeight = Math.min(600, window.innerHeight * 0.8);
                const left = Math.max(0, (window.innerWidth - popupWidth) / 2);
                const top = Math.max(0, (window.innerHeight - popupHeight) / 2);

                // Open popup
                authPopup = window.open(
                    response.auth_url,
                    'inpost_oauth_connect',
                    'width=' + popupWidth + ',height=' + popupHeight +
                    ',left=' + left + ',top=' + top +
                    ',scrollbars=yes,resizable=yes,toolbar=no,menubar=no,location=no,status=no'
                );

                if (!authPopup || authPopup.closed) {
                    showError($t('Popup blocked - please allow popups for this site and try again'));
                    return;
                }

                authPopup.focus();

                // Setup message listener
                window.addEventListener('message', handleAuthMessage);

                // Setup timeout (5 minutes)
                messageTimeout = setTimeout(function() {
                    window.removeEventListener('message', handleAuthMessage);
                    if (authPopup && !authPopup.closed) {
                        authPopup.close();
                    }
                    authPopup = null;
                    showError($t('Authentication timeout - please try again'));
                }, 300000);
            })
            .fail(function (jqXHR, textStatus, errorThrown) {
                let errorMessage = $t('Request failed');

                if (jqXHR.status) {
                    errorMessage = $t('HTTP %1: %2')
                        .replace('%1', jqXHR.status)
                        .replace('%2', errorThrown);
                }

                if (jqXHR.responseJSON && jqXHR.responseJSON.message) {
                    errorMessage = jqXHR.responseJSON.message;
                }

                showError(errorMessage);

                console.error('InPost OAuth connect error:', {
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
        $button.on('click', openAuthPopup);

        // Cleanup on page unload
        $(window).on('unload', function() {
            if (authPopup && !authPopup.closed) {
                authPopup.close();
            }
            if (messageTimeout) {
                clearTimeout(messageTimeout);
            }
            window.removeEventListener('message', handleAuthMessage);
        });
    };
});
