<?php

namespace Micro\Plugin\Security\Configuration\Provider;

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
        return $this->get(self::CFG_PROVIDER_ENC_ALGO, self::ALGO_DEFAULT);
    }

    /**
     * {@inheritDoc}
     */
    public function getSecretKey(): string
    {
        return $this->getKey($this->get(self::CFG_PROVIDER_SECRET_KEY, nullable: false));
    }

    /**
     * {@inheritDoc}
     */
    public function getPublicKey(): string
    {
        if ($this->getEncryptionAlgorithm() !== self::ALGO_DEFAULT) {
            return $this->getKey($this->get(self::CFG_PROVIDER_PUB_KEY, nullable: false));
        }

        $key = $this->get(self::CFG_PROVIDER_PUB_KEY);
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
        return $this->get(self::CFG_PROVIDER_PASSPHRASE);
    }

    protected function getKey(string $key): string
    {
        if (is_file($key)) {
            $key = file_get_contents($key);
        } elseif (strncasecmp($key, 'file://', 7) === 0) {
            throw new \UnexpectedValueException('Unable to read the JWT key file.');
        }

        if ($key === false || $key === '') {
            throw new \UnexpectedValueException('A JWT key is required.');
        }

        if (str_starts_with($this->getEncryptionAlgorithm(), 'HS') && preg_match('/-----BEGIN [A-Z0-9 ]+-----/', $key)) {
            throw new \UnexpectedValueException('A PEM key requires an asymmetric signing algorithm.');
        }

        return $key;
    }

    /**
     * @return int
     */
    public function getLifetimeDefault(): int
    {
        return $this->get(self::CFG_PROVIDER_LIFETIME_DEFAULT, 0, false);
    }
}
