<?php

namespace Micro\Plugin\Security\Facade;

use Firebase\JWT\BeforeValidException;
use Firebase\JWT\ExpiredException;
use Firebase\JWT\SignatureInvalidException;
use Micro\Framework\Kernel\Configuration\Exception\InvalidConfigurationException;
use Micro\Plugin\Security\Token\TokenInterface;

interface SecurityFacadeInterface
{
    /**
     * @param array $parameters
     * @param string|null $providerName
     *
     * @return TokenInterface
     *
     * @throws InvalidConfigurationException
     */
    public function generateToken(array $parameters, ?string $providerName = null): TokenInterface;

    /**
     * @param string $encoded
     * @param string|null $providerName
     *
     * @return TokenInterface
     *
     * @throws InvalidConfigurationException
     * @throws BeforeValidException
     * @throws ExpiredException
     * @throws SignatureInvalidException
     */
    public function decodeToken(string $encoded, ?string $providerName = null): TokenInterface;
}
