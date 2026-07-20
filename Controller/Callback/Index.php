<?php
declare(strict_types=1);

namespace Inpost\VonHalsky\Controller\Callback;

use Inpost\VonHalsky\Service\Auth\OAuth2Service;
use Magento\Framework\App\Action\Action;
use Magento\Framework\App\Action\Context;
use Magento\Framework\Controller\Result\Raw;
use Magento\Framework\Controller\Result\RawFactory;
use Magento\Framework\Session\SessionManagerInterface;
use Psr\Log\LoggerInterface;

class Index extends Action
{
    public function __construct(
        Context $context,
        private readonly RawFactory $resultRawFactory,
        private readonly OAuth2Service $oauth2Service,
        private readonly SessionManagerInterface $session,
        private readonly LoggerInterface $logger
    ) {
        parent::__construct($context);
    }

    /**
     * Execute action - handle OAuth callback
     *
     * @return Raw
     */
    public function execute(): Raw
    {
        $result = $this->resultRawFactory->create();

        try {
            // Get the authorization code from URL parameter
            $code = $this->getRequest()->getParam('code');
            $state = $this->getRequest()->getParam('state');
            $error = $this->getRequest()->getParam('error');
            $errorDescription = $this->getRequest()->getParam('error_description');

            // Log the callback parameters for debugging
            $this->logger->info('InPost OAuth Callback received', [
                'code' => $code ? 'present' : 'missing',
                'state' => $state,
                'error' => $error,
                'error_description' => $errorDescription
            ]);

            if ($error) {
                // Handle OAuth error
                $html = $this->generateErrorHtml($error, $errorDescription);
            } elseif (!$code) {
                // No authorization code received
                $html = $this->generateErrorHtml('missing_code', 'No authorization code received from InPost');
            } else {
                // Successfully received authorization code
                $this->logger->info('InPost OAuth authorization code received successfully', [
                    'code_length' => strlen((string) $code)
                ]);

                // Exchange code for token
                try {
                    $accessToken = $this->oauth2Service->exchangeCodeForToken($code, $state);

                    $this->logger->info('Successfully obtained access token', [
                        'expires' => $accessToken->getExpires(),
                        'has_refresh_token' => $accessToken->getRefreshToken() ? 'yes' : 'no'
                    ]);

                    // Tokens are automatically stored in cache by OAuth2Service
                    $html = $this->generateSuccessHtml(true);

                } catch (\Exception $tokenException) {
                    $this->logger->error('Failed to exchange code for token', [
                        'error' => $tokenException->getMessage()
                    ]);

                    $html = $this->generateSuccessHtml(false); // Auth returned, but token exchange failed
                }
            }

        } catch (\Exception $e) {
            $this->logger->error('Error in InPost OAuth callback', [
                'exception' => $e->getMessage(),
                'trace' => $e->getTraceAsString()
            ]);

            $html = $this->generateErrorHtml('callback_error', 'An error occurred while processing the callback.');
        }

        $result->setContents($html);
        $result->setHeader('Content-Type', 'text/html');

        return $result;
    }

    /**
     * Generate success HTML response
     *
     * @param string $code
     * @param string|null $accessToken
     * @return string
     */
    private function generateSuccessHtml(bool $hasToken): string
    {
        $note = $hasToken
            ? '<p>You can close this window and return to the configuration page.</p>'
            : '<p><em>Note: token exchange did not complete. Please try connecting again.</em></p>';
        $hasTokenJs = $hasToken ? 'true' : 'false';

        return '
        <!DOCTYPE html>
        <html>
        <head>
            <meta charset="utf-8">
            <title>InPost Connection Success</title>
            <style>
                body { font-family: Arial, sans-serif; margin: 50px; background: #f5f5f5; }
                .container { background: white; padding: 30px; border-radius: 8px; box-shadow: 0 2px 10px rgba(0,0,0,0.1); max-width: 600px; margin: 0 auto; }
                .success { color: #28a745; font-size: 18px; margin-bottom: 20px; }
                .close-btn { background: #eb5202; color: white; border: none; padding: 10px 20px; border-radius: 4px; cursor: pointer; margin-top: 20px; }
            </style>
        </head>
        <body>
            <div class="container">
                <h2 class="success">✓ Connection Successful!</h2>
                <p>InPost OAuth authorization completed successfully.</p>
                ' . $note . '
                <button class="close-btn" onclick="window.close()">Close Window</button>
                <script>
                    // Notify the opener (admin config page); the opener validates the message origin.
                    if (window.opener) {
                        window.opener.postMessage({
                            type: "inpost_oauth_success",
                            hasToken: ' . $hasTokenJs . '
                        }, "*");
                    }
                </script>
            </div>
        </body>
        </html>';
    }

    /**
     * Generate error HTML response
     *
     * @param string $error
     * @param string $description
     * @return string
     */
    private function generateErrorHtml(string $error, string $description = ''): string
    {
        // HTML context: entity-encode. JS context: json_encode produces a safe quoted literal.
        $errorHtml = htmlspecialchars($error, ENT_QUOTES, 'UTF-8');
        $descriptionHtml = ($description !== '' && $description !== '0')
            ? '<strong>Description:</strong> ' . htmlspecialchars($description, ENT_QUOTES, 'UTF-8')
            : '';
        $jsFlags = JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP;
        $errorJs = json_encode($error, $jsFlags);
        $descriptionJs = json_encode($description, $jsFlags);

        return '
        <!DOCTYPE html>
        <html>
        <head>
            <meta charset="utf-8">
            <title>InPost Connection Error</title>
            <style>
                body { font-family: Arial, sans-serif; margin: 50px; background: #f5f5f5; }
                .container { background: white; padding: 30px; border-radius: 8px; box-shadow: 0 2px 10px rgba(0,0,0,0.1); max-width: 600px; margin: 0 auto; }
                .error { color: #dc3545; font-size: 18px; margin-bottom: 20px; }
                .error-details { background: #f8d7da; padding: 15px; border-radius: 4px; color: #721c24; }
                .close-btn { background: #6c757d; color: white; border: none; padding: 10px 20px; border-radius: 4px; cursor: pointer; margin-top: 20px; }
            </style>
        </head>
        <body>
            <div class="container">
                <h2 class="error">✗ Connection Failed</h2>
                <p>There was an error connecting to VonHalsky.</p>
                <div class="error-details">
                    <strong>Error:</strong> ' . $errorHtml . '<br>
                    ' . $descriptionHtml . '
                </div>
                <button class="close-btn" onclick="window.close()">Close Window</button>
                <script>
                    // Notify the opener (admin config page); the opener validates the message origin.
                    if (window.opener) {
                        window.opener.postMessage({
                            type: "inpost_oauth_error",
                            error: ' . $errorJs . ',
                            description: ' . $descriptionJs . '
                        }, "*");
                    }
                </script>
            </div>
        </body>
        </html>';
    }
}
