<?php
declare(strict_types=1);

namespace Inpost\VonHalsky\Service;

use Magento\Framework\App\Cache\TypeListInterface;
use Magento\Framework\App\CacheInterface;
use Magento\Framework\App\Config\ReinitableConfigInterface;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\App\Config\Storage\WriterInterface;
use Magento\Framework\Encryption\EncryptorInterface;
use Psr\Log\LoggerInterface;

class ApiTokenManager
{
    const CACHE_KEY_PREFIX = 'inpost_access_token';
    const PKCE_CACHE_KEY_PREFIX = 'inpost_pkce';
    const CONFIG_PATH_REFRESH_TOKEN = 'inpost_vonhalsky/auth/refresh_token';
    const ACCESS_TOKEN_LIFETIME = 540; // 9 minutes in seconds
    const PKCE_PARAMS_LIFETIME = 600; // 10 minutes in seconds

    // Default scope configuration - multistore not implemented
    const DEFAULT_SCOPE = 'default';
    const DEFAULT_SCOPE_ID = 0;

    public function __construct(
        private readonly CacheInterface $appCache,
        private readonly ScopeConfigInterface $scopeConfig,
        private readonly WriterInterface $configWriter,
        private readonly EncryptorInterface $encryptor,
        private readonly TypeListInterface $cacheTypeList,
        private readonly LoggerInterface $logger,
        private readonly ReinitableConfigInterface $reinitableConfig,
        private readonly \Magento\Framework\App\ResourceConnection $resourceConnection
    ) {
    }

    /**
     * Save access token to application cache
     */
    public function saveAccessToken(string $accessToken, ?int $expiresIn = null): void
    {
        $cacheKey = $this->getCacheKey(self::DEFAULT_SCOPE, self::DEFAULT_SCOPE_ID);
        $lifetime = $expiresIn ?? self::ACCESS_TOKEN_LIFETIME;

        // Encrypt the token before storing
        $encryptedToken = $this->encryptor->encrypt($accessToken);

        // Save to application cache with expiration
        $this->appCache->save($encryptedToken, $cacheKey, [], $lifetime);

        $this->logger->info('InPost access token saved to application cache', [
            'scope' => self::DEFAULT_SCOPE,
            'scope_id' => self::DEFAULT_SCOPE_ID,
            'expires_in' => $lifetime . ' seconds',
            'cache_key' => $cacheKey
        ]);
    }

    /**
     * Save refresh token to core_config_data
     */
    public function saveRefreshToken(string $refreshToken): void
    {
        // Encrypt the token before storing
        $encryptedToken = $this->encryptor->encrypt($refreshToken);
        
        // Determine the scope type for config writer
        $scopeType = $this->getScopeType(self::DEFAULT_SCOPE);
        
        // Save to core_config_data
        $this->configWriter->save(
            self::CONFIG_PATH_REFRESH_TOKEN,
            $encryptedToken,
            $scopeType,
            self::DEFAULT_SCOPE_ID
        );
        
        // Clean config cache to ensure new value is loaded
        $this->cacheTypeList->cleanType(\Magento\Framework\App\Cache\Type\Config::TYPE_IDENTIFIER);

        // Reinit config to clear in-memory cache
        $this->reinitableConfig->reinit();

        $this->logger->info('InPost refresh token saved to core_config_data', [
            'scope' => self::DEFAULT_SCOPE,
            'scope_id' => self::DEFAULT_SCOPE_ID,
            'config_path' => self::CONFIG_PATH_REFRESH_TOKEN
        ]);
    }

    /**
     * Get access token from application cache
     */
    public function getAccessToken(): ?string
    {
        $cacheKey = $this->getCacheKey(self::DEFAULT_SCOPE, self::DEFAULT_SCOPE_ID);
        $encryptedToken = $this->appCache->load($cacheKey);

        if (!$encryptedToken) {
            $this->logger->info('InPost access token not found in application cache', [
                'scope' => self::DEFAULT_SCOPE,
                'scope_id' => self::DEFAULT_SCOPE_ID,
                'cache_key' => $cacheKey
            ]);
            return null;
        }

        // Decrypt the token before returning
        $token = $this->encryptor->decrypt($encryptedToken);

        return $token;
    }

    /**
     * Get refresh token from core_config_data
     */
    public function getRefreshToken(): ?string
    {
        $scopeType = $this->getScopeType(self::DEFAULT_SCOPE);

        $encryptedToken = $this->scopeConfig->getValue(
            self::CONFIG_PATH_REFRESH_TOKEN,
            $scopeType,
            self::DEFAULT_SCOPE_ID
        );

        if (empty($encryptedToken)) {
            $this->logger->info('InPost refresh token not found in default scope', [
                'scope' => self::DEFAULT_SCOPE,
                'scope_id' => self::DEFAULT_SCOPE_ID,
                'config_path' => self::CONFIG_PATH_REFRESH_TOKEN
            ]);
            return null;
        }

        // Decrypt the token before returning
        $token = $this->encryptor->decrypt($encryptedToken);

        $this->logger->info('InPost refresh token retrieved from core_config_data', [
            'scope' => self::DEFAULT_SCOPE,
            'scope_id' => self::DEFAULT_SCOPE_ID,
            'config_path' => self::CONFIG_PATH_REFRESH_TOKEN
        ]);

        return $token;
    }


    /**
     * Get refresh token directly from DB, bypassing config cache.
     * Use when fresh read is required after another process may have updated the token.
     *
     * @return string|null
     */
    public function getRefreshTokenFromDb(): ?string
    {
        $connection = $this->resourceConnection->getConnection();
        $tableName = $this->resourceConnection->getTableName('core_config_data');

        $select = $connection->select()
            ->from($tableName, ['value'])
            ->where('path = ?', self::CONFIG_PATH_REFRESH_TOKEN)
            ->where('scope = ?', self::DEFAULT_SCOPE)
            ->where('scope_id = ?', self::DEFAULT_SCOPE_ID);

        $encryptedToken = $connection->fetchOne($select);

        if (empty($encryptedToken)) {
            $this->logger->info('InPost refresh token not found in DB (direct query)', [
                'scope' => self::DEFAULT_SCOPE,
                'scope_id' => self::DEFAULT_SCOPE_ID,
                'config_path' => self::CONFIG_PATH_REFRESH_TOKEN
            ]);
            return null;
        }

        // Decrypt the token before returning
        $token = $this->encryptor->decrypt($encryptedToken);

        $this->logger->info('InPost refresh token retrieved from DB (direct query)', [
            'scope' => self::DEFAULT_SCOPE,
            'scope_id' => self::DEFAULT_SCOPE_ID,
            'config_path' => self::CONFIG_PATH_REFRESH_TOKEN
        ]);

        return $token;
    }

    /**
     * Remove access token from application cache
     */
    public function removeAccessToken(): void
    {
        $cacheKey = $this->getCacheKey(self::DEFAULT_SCOPE, self::DEFAULT_SCOPE_ID);
        $this->appCache->remove($cacheKey);

        $this->logger->info('InPost access token removed from application cache', [
            'scope' => self::DEFAULT_SCOPE,
            'scope_id' => self::DEFAULT_SCOPE_ID,
            'cache_key' => $cacheKey
        ]);
    }

    /**
     * Remove refresh token from core_config_data
     */
    public function removeRefreshToken(): void
    {
        $scopeType = $this->getScopeType(self::DEFAULT_SCOPE);
        
        $this->configWriter->delete(
            self::CONFIG_PATH_REFRESH_TOKEN,
            $scopeType,
            self::DEFAULT_SCOPE_ID
        );
        
        // Clean config cache
        $this->cacheTypeList->cleanType(\Magento\Framework\App\Cache\Type\Config::TYPE_IDENTIFIER);

        // Reinit config to clear in-memory cache
        $this->reinitableConfig->reinit();

        $this->logger->info('InPost refresh token removed from core_config_data', [
            'scope' => self::DEFAULT_SCOPE,
            'scope_id' => self::DEFAULT_SCOPE_ID,
            'config_path' => self::CONFIG_PATH_REFRESH_TOKEN
        ]);
    }

    /**
     * Remove all tokens
     */
    public function removeAllTokens(): void
    {
        $this->removeAccessToken();
        $this->removeRefreshToken();
        
        $this->logger->info('All InPost tokens removed', [
            'scope' => self::DEFAULT_SCOPE,
            'scope_id' => self::DEFAULT_SCOPE_ID
        ]);
    }

    /**
     * Check if access token exists and is valid
     */
    public function hasValidAccessToken(): bool
    {
        $token = $this->getAccessToken();
        return $token !== null && $token !== '' && $token !== '0';
    }


    /**
     * Generate cache key for access token based on scope
     */
    private function getCacheKey(string $scope, int $scopeId): string
    {
        return self::CACHE_KEY_PREFIX . '_' . $scope . '_' . $scopeId;
    }

    /**
     * Convert scope string to Magento scope type
     */
    private function getScopeType(string $scope): string
    {
        return match ($scope) {
            'store' => ScopeInterface::SCOPE_STORE,
            'website' => ScopeInterface::SCOPE_WEBSITE,
            default => ScopeConfigInterface::SCOPE_TYPE_DEFAULT,
        };
    }

    /**
     * Save PKCE parameters to application cache (shared across all areas)
     *
     * @param string $state OAuth state parameter used as cache key
     * @param string $codeVerifier PKCE code verifier
     * @param int|null $lifetime Cache lifetime in seconds
     * @return void
     */
    public function savePkceParams(string $state, string $codeVerifier, ?int $lifetime = null): void
    {
        $cacheKey = $this->getPkceCacheKey($state);
        $lifetime ??= self::PKCE_PARAMS_LIFETIME;

        // Encrypt the code verifier before storing
        $encryptedCodeVerifier = $this->encryptor->encrypt($codeVerifier);

        // Use application-level cache which is shared across admin/frontend areas
        $this->appCache->save($encryptedCodeVerifier, $cacheKey, [], $lifetime);

        $this->logger->info('InPost PKCE parameters saved to application cache', [
            'state_preview' => substr($state, 0, 10) . '...',
            'full_state' => $state,
            'expires_in' => $lifetime . ' seconds',
            'cache_key' => $cacheKey
        ]);
    }

    /**
     * Get PKCE code verifier from application cache
     *
     * @param string $state OAuth state parameter used as cache key
     * @return string|null
     */
    public function getPkceCodeVerifier(string $state): ?string
    {
        $cacheKey = $this->getPkceCacheKey($state);

        // Use application-level cache which is shared across admin/frontend areas
        $encryptedCodeVerifier = $this->appCache->load($cacheKey);

        if (!$encryptedCodeVerifier) {
            $this->logger->warning('InPost PKCE code verifier not found in application cache', [
                'state_preview' => substr($state, 0, 10) . '...',
                'full_state' => $state,
                'cache_key' => $cacheKey
            ]);
            return null;
        }

        // Decrypt the code verifier before returning
        $codeVerifier = $this->encryptor->decrypt($encryptedCodeVerifier);

        $this->logger->info('InPost PKCE code verifier retrieved from application cache', [
            'state_preview' => substr($state, 0, 10) . '...',
            'full_state' => $state,
            'cache_key' => $cacheKey,
            'code_verifier_length' => strlen($codeVerifier)
        ]);

        return $codeVerifier;
    }

    /**
     * Remove PKCE parameters from application cache
     *
     * @param string $state OAuth state parameter used as cache key
     * @return void
     */
    public function removePkceParams(string $state): void
    {
        $cacheKey = $this->getPkceCacheKey($state);

        // Use application-level cache which is shared across admin/frontend areas
        $this->appCache->remove($cacheKey);

        $this->logger->info('InPost PKCE parameters removed from application cache', [
            'state_preview' => substr($state, 0, 10) . '...',
            'cache_key' => $cacheKey
        ]);
    }

    /**
     * Generate cache key for PKCE parameters
     *
     * @param string $state OAuth state parameter
     * @return string
     */
    private function getPkceCacheKey(string $state): string
    {
        return self::PKCE_CACHE_KEY_PREFIX . '_' . $state;
    }
}
