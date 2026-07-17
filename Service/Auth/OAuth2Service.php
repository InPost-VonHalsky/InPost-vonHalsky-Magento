<?php
declare(strict_types=1);

namespace Inpost\VonHalsky\Service\Auth;

use GuzzleHttp\Client as HttpClient;
use Inpost\VonHalsky\Exception\InvalidRefreshTokenException;
use Inpost\VonHalsky\Helper\Config;
use Inpost\VonHalsky\Service\ApiTokenManager;
use League\OAuth2\Client\Provider\GenericProvider;
use League\OAuth2\Client\Token\AccessToken;
use Magento\Framework\App\RequestInterface;
use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\Session\SessionManagerInterface;
use Psr\Log\LoggerInterface;

class OAuth2Service
{
    private const ACCESS_TOKEN_LIFETIME = 540; // 9 minutes
    private const REFRESH_TOKEN_LIFETIME = 2592000; // 30 days

    private ?GenericProvider $provider = null;

    public function __construct(
        private readonly Config $configHelper,
        private readonly LoggerInterface $logger,
        private readonly RequestInterface $request,
        private readonly SessionManagerInterface $session,
        private readonly ApiTokenManager $tokenManager
    ) {
    }

    /**
     * Get OAuth2 provider instance
     *
     * @return GenericProvider
     */
    private function getProvider(): GenericProvider
    {
        if (!$this->provider instanceof \League\OAuth2\Client\Provider\GenericProvider) {
            // Create provider without client secret for auth URL generation
            $this->provider = new GenericProvider([
                'clientId' => $this->configHelper->getClientId(),
                'clientSecret' => '', // Don't pass secret here - we'll handle auth manually
                'redirectUri' => $this->getRedirectUri(),
                'urlAuthorize' => 'https://stage-account.inpost-group.com/oauth2/authorize',
                'urlAccessToken' => 'https://stage-account.inpost-group.com/oauth2/token',
                'urlResourceOwnerDetails' => 'https://stage-account.inpost-group.com/oauth2/userinfo',
                'pkceMethod' => \League\OAuth2\Client\Provider\GenericProvider::PKCE_METHOD_S256
            ]);
        }

        return $this->provider;
    }


    /**
     * Get redirect URI
     *
     * @return string
     */
    private function getRedirectUri(): string
    {
        // Get base URL from configuration
        $baseUrl = $this->configHelper->getBaseUrl();

        $this->logger->info('Getting redirect URI', [
            'configured_base_url' => $baseUrl,
            'has_configured_url' => $baseUrl !== null && $baseUrl !== '' && $baseUrl !== '0'
        ]);

        if ($baseUrl !== null && $baseUrl !== '' && $baseUrl !== '0') {
            $redirectUri = rtrim($baseUrl, '/') . '/inpost_vonhalsky/callback';
            $this->logger->info('Using configured base URL for redirect URI', [
                'redirect_uri' => $redirectUri
            ]);
            return $redirectUri;
        }

        // Fallback to building URL from current request
        $fallbackBaseUrl = $this->request->getScheme() . '://' . $this->request->getHttpHost();
        $redirectUri = $fallbackBaseUrl . '/inpost_vonhalsky/callback';

        $this->logger->info('Using fallback base URL for redirect URI', [
            'fallback_base_url' => $fallbackBaseUrl,
            'redirect_uri' => $redirectUri
        ]);

        return $redirectUri;
    }

    /**
     * Exchange authorization code for access token
     *
     * @param string $code
     * @param string $state OAuth state parameter used to retrieve code_verifier
     * @return AccessToken
     * @throws LocalizedException
     */
    public function exchangeCodeForToken(string $code, string $state): AccessToken
    {
        try {
            // Retrieve code_verifier from cache using state parameter
            $codeVerifier = $this->tokenManager->getPkceCodeVerifier($state);

            if (!$codeVerifier) {
                throw new \Exception('PKCE code_verifier not found or expired. Please retry the authorization flow.');
            }

            // Log configuration and request details
            $this->logger->info('OAuth2 Token Exchange Configuration', [
                'client_id' => $this->configHelper->getClientId(),
                'client_secret_length' => strlen($this->configHelper->getClientSecret() ?? ''),
                'redirect_uri' => $this->getRedirectUri(),
                'token_url' => 'https://stage-account.inpost-group.com/oauth2/token',
                'auth_method' => 'Manual HTTP Basic Auth',
                'code_length' => strlen($code),
                'state' => $state,
                'code_verifier_retrieved' => true
            ]);

            // Prepare request data
            $postData = [
                'grant_type' => 'authorization_code',
                'code' => $code,
                'redirect_uri' => $this->getRedirectUri(),
                'code_verifier' => $codeVerifier
            ];

            // Create Basic Auth header
            $clientId = $this->configHelper->getClientId();
            $clientSecret = $this->configHelper->getClientSecret();

            // Log client secret details for debugging (safely)
            $this->logger->info('Client credentials check', [
                'client_id' => $clientId,
                'client_secret_length' => strlen($clientSecret ?? ''),
                'client_secret_first_chars' => $clientSecret ? substr($clientSecret, 0, 3) . '...' : 'null',
                'client_secret_looks_encrypted' => $clientSecret && str_starts_with($clientSecret, '0:')
            ]);

            $credentials = base64_encode($clientId . ':' . $clientSecret);

            $this->logger->info('Sending manual token exchange request', [
                'grant_type' => 'authorization_code',
                'code_present' => $code !== '' && $code !== '0',
                'code_verifier_present' => $codeVerifier !== '' && $codeVerifier !== '0',
                'auth_header' => 'Basic ' . substr($credentials, 0, 20) . '...',
                'post_data_keys' => array_keys($postData),
                'post_data' => $postData
            ]);

            // Create HTTP client and send request
            $httpClient = new HttpClient();
            $response = $httpClient->post('https://stage-account.inpost-group.com/oauth2/token', [
                'headers' => [
                    'Authorization' => 'Basic ' . $credentials,
                    'Content-Type' => 'application/x-www-form-urlencoded',
                    'Accept' => 'application/json'
                ],
                'form_params' => $postData
            ]);

            $responseBody = $response->getBody()->getContents();
            $responseData = json_decode($responseBody, true);

            $this->logger->info('Token exchange response', [
                'status_code' => $response->getStatusCode(),
                'has_access_token' => isset($responseData['access_token']),
                'has_refresh_token' => isset($responseData['refresh_token']),
                'token_type' => $responseData['token_type'] ?? 'unknown'
            ]);

            if (!isset($responseData['access_token'])) {
                throw new \Exception('No access token in response: ' . $responseBody);
            }

            // Create AccessToken object manually
            $accessToken = new AccessToken($responseData);

            $this->logger->info('Successfully created access token object', [
                'expires' => $accessToken->getExpires(),
                'has_refresh_token' => $accessToken->getRefreshToken() ? 'yes' : 'no'
            ]);

            // Store tokens in database
            $this->storeTokensInDatabase($accessToken);

            // Clean up PKCE parameters from cache after successful exchange
            $this->tokenManager->removePkceParams($state);

            return $accessToken;

        } catch (\GuzzleHttp\Exception\ClientException $e) {
            $responseBody = $e->getResponse()->getBody()->getContents();

            $this->logger->error('HTTP Client Exception', [
                'error' => $e->getMessage(),
                'status_code' => $e->getResponse()->getStatusCode(),
                'response_body' => $responseBody,
                'client_id' => $this->configHelper->getClientId()
            ]);

            throw new LocalizedException(
                __('OAuth2 HTTP Error: %1. Response: %2', $e->getMessage(), $responseBody)
            );

        } catch (\Exception $e) {
            $this->logger->error('Failed to exchange code for token', [
                'error' => $e->getMessage(),
                'error_class' => $e::class,
                'code_length' => strlen($code),
                'trace' => $e->getTraceAsString()
            ]);

            throw new LocalizedException(
                __('Failed to exchange authorization code for access token: %1', $e->getMessage())
            );
        }
    }

    /**
     * Refresh access token
     *
     * @param string $refreshToken
     * @return AccessToken
     * @throws LocalizedException
     */
    public function refreshToken(string $refreshToken): AccessToken
    {
        try {
            $this->logger->info('Attempting to refresh access token', [
                'refresh_token_preview' => substr($refreshToken, 0, 20) . '...',
                'auth_method' => 'Manual HTTP Basic Auth'
            ]);

            // Prepare request data
            $postData = [
                'grant_type' => 'refresh_token',
                'refresh_token' => $refreshToken
            ];

            // Create Basic Auth header
            $credentials = base64_encode($this->configHelper->getClientId() . ':' . $this->configHelper->getClientSecret());

            $this->logger->info('Sending manual refresh token request', [
                'grant_type' => 'refresh_token',
                'refresh_token_present' => $refreshToken !== '' && $refreshToken !== '0',
                'auth_header' => 'Basic ' . substr($credentials, 0, 20) . '...',
                'post_data_keys' => array_keys($postData)
            ]);

            // Create HTTP client and send request
            $httpClient = new HttpClient();
            $response = $httpClient->post('https://stage-account.inpost-group.com/oauth2/token', [
                'headers' => [
                    'Authorization' => 'Basic ' . $credentials,
                    'Content-Type' => 'application/x-www-form-urlencoded',
                    'Accept' => 'application/json'
                ],
                'form_params' => $postData
            ]);

            $responseBody = $response->getBody()->getContents();
            $responseData = json_decode($responseBody, true);

            $this->logger->info('Refresh token response', [
                'status_code' => $response->getStatusCode(),
                'has_access_token' => isset($responseData['access_token']),
                'has_refresh_token' => isset($responseData['refresh_token']),
                'token_type' => $responseData['token_type'] ?? 'unknown'
            ]);

            if (!isset($responseData['access_token'])) {
                throw new \Exception('No access token in refresh response: ' . $responseBody);
            }

            // Create AccessToken object manually
            $accessToken = new AccessToken($responseData);

            $this->logger->info('Successfully refreshed access token', [
                'expires' => $accessToken->getExpires(),
                'has_refresh_token' => $accessToken->getRefreshToken() ? 'yes' : 'no'
            ]);

            // Store new tokens in database
            $this->storeTokensInDatabase($accessToken);

            return $accessToken;

        } catch (\GuzzleHttp\Exception\ClientException $e) {
            $responseBody = $e->getResponse()->getBody()->getContents();
            $statusCode = $e->getResponse()->getStatusCode();
            $responseData = json_decode($responseBody, true);

            $this->logger->error('HTTP Client Exception during refresh', [
                'error' => $e->getMessage(),
                'status_code' => $statusCode,
                'response_body' => $responseBody,
                'client_id' => $this->configHelper->getClientId()
            ]);

            // Check if refresh token is actually invalid (not a temporary failure)
            $isInvalidGrant = isset($responseData['error']) && $responseData['error'] === 'invalid_grant';
            $isUnauthorized = $statusCode === 401;

            if ($isInvalidGrant || $isUnauthorized) {
                throw new InvalidRefreshTokenException(
                    'Refresh token is invalid or expired: ' . ($responseData['error_description'] ?? $responseBody)
                );
            }

            // For other client errors (4xx), re-throw as LocalizedException
            throw new LocalizedException(
                __('OAuth2 Refresh Error: %1. Response: %2', $e->getMessage(), $responseBody)
            );

        } catch (\Exception $e) {
            $this->logger->error('Failed to refresh token', [
                'error' => $e->getMessage(),
                'error_class' => $e::class,
                'trace' => $e->getTraceAsString()
            ]);

            throw new LocalizedException(
                __('Failed to refresh access token: %1', $e->getMessage())
            );
        }
    }

    /**
     * Get authorization URL with PKCE
     *
     * @return array ['url' => string, 'state' => string, 'code_verifier' => string]
     */
    public function getAuthorizationUrl(): array
    {
        $provider = $this->getProvider();
        $authUrl = $provider->getAuthorizationUrl([
            'scope' => 'api:categories:read api:offers:read api:offers:write api:orders:read api:orders:write'
        ]);

        $codeVerifier = (string)$provider->getPkceCode();
        $state = $provider->getState();

        // Store code_verifier in cache keyed by state (persists across admin/frontend sessions)
        $this->tokenManager->savePkceParams($state, $codeVerifier);

        $this->logger->info('PKCE parameters generated and stored', [
            'state' => $state,
            'code_verifier_length' => strlen($codeVerifier)
        ]);

        return [
            'url' => $authUrl,
            'state' => $state,
            'code_verifier' => $codeVerifier,
        ];
    }

    /**
     * Generate code verifier for PKCE
     *
     * @return string
     */
    private function generateCodeVerifier(): string
    {
        return rtrim(strtr(base64_encode(random_bytes(32)), '+/', '-_'), '=');
    }

    /**
     * Generate code challenge for PKCE
     *
     * @param string $codeVerifier
     * @return string
     */
    private function generateCodeChallenge(string $codeVerifier): string
    {
        return rtrim(strtr(base64_encode(hash('sha256', $codeVerifier, true)), '+/', '-_'), '=');
    }

    /**
     * Store access and refresh tokens in database
     *
     * @param AccessToken $accessToken
     * @return void
     */
    public function storeTokensInDatabase(AccessToken $accessToken): void
    {
        try {
            $this->logger->info('Storing tokens in database (default scope)');

            // Store access token with expiration
            $this->tokenManager->saveAccessToken(
                $accessToken->getToken(),
                self::ACCESS_TOKEN_LIFETIME
            );

            $this->logger->info('Access token stored in database', [
                'expires_in' => self::ACCESS_TOKEN_LIFETIME . ' seconds',
                'token_preview' => substr($accessToken->getToken(), 0, 20) . '...'
            ]);

            // Store refresh token if available
            if ($accessToken->getRefreshToken()) {
                $this->tokenManager->saveRefreshToken(
                    $accessToken->getRefreshToken()
                );

                $this->logger->info('Refresh token stored in database', [
                    'token_preview' => substr($accessToken->getRefreshToken(), 0, 20) . '...'
                ]);
            }

        } catch (\Exception $e) {
            $this->logger->error('Failed to store tokens in database', [
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString()
            ]);
        }
    }

    /**
     * Get access token from database
     *
     * @return string|null
     */
    public function getAccessTokenFromDatabase(): ?string
    {
        try {
            $token = $this->tokenManager->getAccessToken();

            if ($token) {
                return $token;
            }

            $this->logger->info('No access token found in database');
            return null;

        } catch (\Exception $e) {
            $this->logger->error('Failed to retrieve access token from database', [
                'error' => $e->getMessage()
            ]);
            return null;
        }
    }

    /**
     * Get refresh token from database (direct DB query, bypasses config cache)
     *
     * @return string|null
     */
    public function getRefreshTokenFromDatabase(): ?string
    {
        try {
            // Use direct DB query to bypass potentially stale config cache
            $token = $this->tokenManager->getRefreshTokenFromDb();

            if ($token) {
                $this->logger->info('Refresh token retrieved from database (direct query)', [
                    'token_preview' => substr($token, 0, 20) . '...'
                ]);
                return $token;
            }

            $this->logger->info('No refresh token found in database');
            return null;

        } catch (\Exception $e) {
            $this->logger->error('Failed to retrieve refresh token from database', [
                'error' => $e->getMessage()
            ]);
            return null;
        }
    }

    /**
     * Get valid access token - from database or refresh if needed
     *
     * @return string|null
     * @throws LocalizedException
     */
    public function getValidAccessToken(): ?string
    {
        // Try to get access token from database first
        $accessToken = $this->getAccessTokenFromDatabase();

        if ($accessToken) {
            return $accessToken;
        }

        // If no access token, try to refresh using refresh token
        $refreshToken = $this->getRefreshTokenFromDatabase();

        if ($refreshToken) {
            $this->logger->info('Access token expired, attempting to refresh');

            try {
                $newAccessToken = $this->refreshToken($refreshToken);
                $this->storeTokensInDatabase($newAccessToken);

                return $newAccessToken->getToken();

            } catch (InvalidRefreshTokenException $e) {
                // Refresh token is actually invalid - must clear and require reconnect
                $this->logger->error('Refresh token is invalid or expired', [
                    'error' => $e->getMessage()
                ]);
                $this->clearTokensFromDatabase();
                throw new LocalizedException(__('InPost authentication expired. Please reconnect to InPost.'));
            } catch (\Exception $e) {
                // Temporary failure - keep refresh token for retry
                $this->logger->warning('Token refresh failed (temporary)', [
                    'error' => $e->getMessage(),
                    'error_class' => $e::class
                ]);
                throw new LocalizedException(__('InPost API temporarily unavailable. Please try again later.'));
            }
        }

        $this->logger->info('No valid tokens found, user needs to reconnect');
        return null;
    }

    /**
     * Clear tokens from database
     *
     * @return void
     */
    public function clearTokensFromDatabase(): void
    {
        try {
            $this->tokenManager->removeAllTokens();

            $this->logger->info('Tokens cleared from database (default scope)');

        } catch (\Exception $e) {
            $this->logger->error('Failed to clear tokens from database', [
                'error' => $e->getMessage()
            ]);
        }
    }

    /**
     * Show valid access token information
     *
     * @return array
     * @throws LocalizedException
     */
    public function showValidAccessToken(): array
    {
        try {
            $accessToken = $this->getValidAccessToken();

            if (!$accessToken) {
                return [
                    'success' => false,
                    'message' => 'No valid access token available. Please reconnect to InPost.',
                    'token' => null,
                    'token_preview' => null,
                    'expires_at' => null,
                    'is_expired' => true,
                    'cache_status' => 'not_found'
                ];
            }

            // Get token info from database
            $storedToken = $this->getAccessTokenFromDatabase();
            $refreshToken = $this->getRefreshTokenFromDatabase();

            $this->logger->info('Displaying access token information', [
                'has_access_token' => $accessToken !== '' && $accessToken !== '0',
                'has_refresh_token' => $refreshToken !== null && $refreshToken !== '' && $refreshToken !== '0',
                'token_preview' => substr($accessToken, 0, 20) . '...'
            ]);

            return [
                'success' => true,
                'message' => 'Valid access token found',
                'token' => $accessToken,
                'token_preview' => substr($accessToken, 0, 20) . '...',
                'token_length' => strlen($accessToken),
                'expires_at' => time() + self::ACCESS_TOKEN_LIFETIME,
                'expires_in_seconds' => self::ACCESS_TOKEN_LIFETIME,
                'is_expired' => false,
                'storage_status' => $storedToken ? 'stored' : 'refreshed',
                'has_refresh_token' => $refreshToken !== null && $refreshToken !== '' && $refreshToken !== '0',
                'refresh_token_preview' => $refreshToken ? substr($refreshToken, 0, 20) . '...' : null,
                'organization_id' => $this->configHelper->getOrganizationId(),
                'client_id' => $this->configHelper->getClientId()
            ];

        } catch (\Exception $e) {
            $this->logger->error('Failed to show access token information', [
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString()
            ]);

            return [
                'success' => false,
                'message' => 'Error retrieving access token: ' . $e->getMessage(),
                'token' => null,
                'token_preview' => null,
                'expires_at' => null,
                'is_expired' => true,
                'storage_status' => 'error',
                'error' => $e->getMessage()
            ];
        }
    }

    /**
     * Check if user is connected (has valid tokens)
     *
     * @return bool
     */
    public function isConnected(): bool
    {
        // Check default scope for access token or refresh token
        return $this->tokenManager->hasValidAccessToken() ||
               $this->getRefreshTokenFromDatabase() !== null;
    }
}
