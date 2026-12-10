<?php

namespace Micro\Plugin\Security\Configuration\Provider;

use Firebase\JWT\JWT;
use Micro\Framework\Kernel\Configuration\Exception\InvalidConfigurationException;
use Micro\Framework\Kernel\Configuration\PluginRoutingKeyConfiguration;

class ProviderConfiguration extends PluginRoutingKeyConfiguration implements ProviderConfigurationInterface
{

    const CFG_PROVIDER_ENC_ALGO = 'SECURITY_TOKEN_PROVIDER_%s_ALGORITHM';
    const CFG_PROVIDER_SECRET_KEY = 'SECURITY_TOKEN_PROVIDER_%s_SECRET';
    const CFG_PROVIDER_PUB_KEY = 'SECURITY_TOKEN_PROVIDER_%s_PUBLIC';
    const CFG_PROVIDER_PASSPHRASE = 'SECURITY_TOKEN_PROVIDER_%s_PASSPHRASE';
    const CFG_PROVIDER_LIFETIME_DEFAULT = 'SECURITY_TOKEN_PROVIDER_%s_LIFETIME';

    /**
     * {@inheritDoc}
     */
    public function getEncryptionAlgorithm(): string
    {
        $algorithm = $this->getString(self::CFG_PROVIDER_ENC_ALGO, self::ALGO_DEFAULT, false);
        if (!isset(JWT::$supported_algs[$algorithm])) {
            throw new InvalidConfigurationException(sprintf('Configuration key "%s" must specify a supported JWT algorithm.', $this->cfg(self::CFG_PROVIDER_ENC_ALGO)));
        }

        return $algorithm;
    }

    /**
     * {@inheritDoc}
     */
    public function getSecretKey(): string
    {
        return $this->getKey($this->getString(self::CFG_PROVIDER_SECRET_KEY, nullable: false));
    }

    /**
     * {@inheritDoc}
     */
    public function getPublicKey(): string
    {
        if ($this->getEncryptionAlgorithm() !== self::ALGO_DEFAULT) {
            return $this->getKey($this->getString(self::CFG_PROVIDER_PUB_KEY, nullable: false));
        }

        $key = $this->getString(self::CFG_PROVIDER_PUB_KEY);
        if ($key === null || $key === '') {
            return $this->getSecretKey();
        }

        return $this->getKey($key);
    }

    /**
     * {@inheritDoc}
     */
    public function getPassphrase(): ?string
    {
        return $this->getString(self::CFG_PROVIDER_PASSPHRASE);
    }

    private function getString(string $setting, ?string $default = null, bool $nullable = true): ?string
    {
        $value = $this->get($setting, $default, $nullable);
        if ($value === null && $nullable) {
            return null;
        }
        if (!is_string($value)) {
            throw new InvalidConfigurationException(sprintf('Configuration key "%s" must be a string.', $this->cfg($setting)));
        }

        return $value;
    }

    protected function getKey(string $key): string
    {
        if (is_file($key)) {
            $key = @file_get_contents($key);
        } elseif (strncasecmp($key, 'file://', 7) === 0) {
            throw new InvalidConfigurationException(sprintf('Unable to read the JWT key file for provider "%s".', $this->configRoutingKey));
        }

        if ($key === false || $key === '') {
            throw new InvalidConfigurationException(sprintf('The JWT key for provider "%s" must be readable and non-empty.', $this->configRoutingKey));
        }

        if (str_starts_with($this->getEncryptionAlgorithm(), 'HS') && preg_match('/-----BEGIN [A-Z0-9 ]+-----/', $key)) {
            throw new InvalidConfigurationException(sprintf('A PEM key for provider "%s" requires an asymmetric signing algorithm.', $this->configRoutingKey));
        }

        return $key;
    }

    /**
     * @return int
     */
    public function getLifetimeDefault(): int
    {
        $lifetime = $this->get(self::CFG_PROVIDER_LIFETIME_DEFAULT, 0, false);
        if (!is_numeric($lifetime) || (int) $lifetime != $lifetime) {
            throw new InvalidConfigurationException(sprintf('Configuration key "%s" must contain an integer.', $this->cfg(self::CFG_PROVIDER_LIFETIME_DEFAULT)));
        }

        return (int) $lifetime;
    }
}
