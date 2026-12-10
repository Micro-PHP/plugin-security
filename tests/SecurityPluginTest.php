<?php

declare(strict_types=1);

namespace Micro\Plugin\Security\Tests;

use Firebase\JWT\ExpiredException;
use Firebase\JWT\JWT;
use Firebase\JWT\Key;
use Firebase\JWT\SignatureInvalidException;
use Micro\Framework\Kernel\AppModeEnum;
use Micro\Framework\Kernel\Configuration\DefaultApplicationConfiguration;
use Micro\Framework\Kernel\Configuration\Exception\InvalidConfigurationException;
use Micro\Framework\Kernel\Kernel;
use Micro\Plugin\Security\Configuration\Provider\ProviderConfiguration;
use Micro\Plugin\Security\Facade\SecurityFacadeInterface;
use Micro\Plugin\Security\SecurityBootstrap;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

final class SecurityPluginTest extends TestCase
{
    public function testDefaultAndNamedProvidersUseTheirOwnKeys(): void
    {
        $default = bin2hex(random_bytes(32));
        $partner = bin2hex(random_bytes(32));
        $facade = $this->facade([
            'SECURITY_TOKEN_PROVIDER_DEFAULT_SECRET' => $default,
            'SECURITY_TOKEN_PROVIDER_PARTNER_SECRET' => $partner,
            'SECURITY_TOKEN_PROVIDER_PARTNER_PUBLIC' => '',
        ]);

        foreach ([[$default, null], [$partner, 'partner']] as [$key, $name]) {
            $token = $facade->generateToken(['sub' => 'account-42'], $name);
            self::assertSame('account-42', JWT::decode($token->getSource(), new Key($key, 'HS256'))->sub);
            $decoded = $facade->decodeToken($token->getSource(), $name);
            self::assertSame($token->getSource(), $decoded->getSource());
            self::assertSame(['sub' => 'account-42'], $decoded->getParameters());
        }

        $named = $facade->generateToken(['sub' => 'partner-account'], 'partner');
        $this->expectException(SignatureInvalidException::class);
        $facade->decodeToken($named->getSource());
    }

    public function testRsaProviderSignsWithThePrivateKeyAndReadsWithThePublicKey(): void
    {
        $pair = openssl_pkey_new(['private_key_type' => OPENSSL_KEYTYPE_RSA, 'private_key_bits' => 2048]);
        self::assertNotFalse($pair);
        self::assertTrue(openssl_pkey_export($pair, $privatePem, 'test-passphrase'));
        $publicPem = openssl_pkey_get_details($pair)['key'];
        $facade = $this->facade([
            'SECURITY_TOKEN_PROVIDER_REALM_ALGORITHM' => 'RS256',
            'SECURITY_TOKEN_PROVIDER_REALM_SECRET' => $privatePem,
            'SECURITY_TOKEN_PROVIDER_REALM_PASSPHRASE' => 'test-passphrase',
            'SECURITY_TOKEN_PROVIDER_REALM_PUBLIC' => $publicPem,
        ]);

        $jwt = $facade->generateToken(['sub' => 'realm-user'], 'realm')->getSource();
        self::assertSame('realm-user', JWT::decode($jwt, new Key($publicPem, 'RS256'))->sub);
        self::assertSame('realm-user', $facade->decodeToken($jwt, 'realm')->getParameter('sub', null));
    }

    #[TestWith([[]])]
    #[TestWith([['SECURITY_TOKEN_PROVIDER_REALM_PUBLIC' => '']])]
    #[TestWith([['SECURITY_TOKEN_PROVIDER_REALM_PUBLIC' => ['invalid']]])]
    public function testRsaVerificationRequiresTheConfiguredPublicKey(array $settings): void
    {
        $facade = $this->facade($settings + ['SECURITY_TOKEN_PROVIDER_REALM_ALGORITHM' => 'RS256']);

        $this->expectException(InvalidConfigurationException::class);
        $this->expectExceptionMessage('SECURITY_TOKEN_PROVIDER_REALM_PUBLIC');
        $facade->decodeToken('unused', 'realm');
    }

    public function testRejectsExpiredTokens(): void
    {
        $facade = $this->facade(['SECURITY_TOKEN_PROVIDER_DEFAULT_SECRET' => bin2hex(random_bytes(32))]);
        $token = $facade->generateToken(['sub' => 'account-42', 'exp' => time() - 60]);
        $this->expectException(ExpiredException::class);
        $facade->decodeToken($token->getSource());
    }

    #[TestWith([[]])]
    #[TestWith([['SECURITY_TOKEN_PROVIDER_DEFAULT_SECRET' => '']])]
    #[TestWith([['SECURITY_TOKEN_PROVIDER_DEFAULT_SECRET' => 12345]])]
    public function testRequiresAnExplicitSigningKey(array $settings): void
    {
        $facade = $this->facade($settings);
        $this->expectException(InvalidConfigurationException::class);
        $this->expectExceptionMessage('SECURITY_TOKEN_PROVIDER_DEFAULT_SECRET');
        $facade->generateToken(['sub' => 'account-42']);
    }

    public function testJwt7RejectsShortHs256Keys(): void
    {
        $facade = $this->facade(['SECURITY_TOKEN_PROVIDER_DEFAULT_SECRET' => str_repeat('x', 31)]);
        $this->expectException(\DomainException::class);
        $facade->generateToken(['sub' => 'account-42']);
    }

    public function testAnExplicitKeyFileMustExist(): void
    {
        $path = sys_get_temp_dir() . '/missing-' . bin2hex(random_bytes(16));
        $facade = $this->facade(['SECURITY_TOKEN_PROVIDER_DEFAULT_SECRET' => 'file://' . $path]);
        $this->expectException(InvalidConfigurationException::class);
        $this->expectExceptionMessage('key file');
        $facade->generateToken(['sub' => 'account-42']);
    }

    public function testReportsAnEmptyKeyFile(): void
    {
        $file = tempnam(sys_get_temp_dir(), 'empty-jwt-key-');
        try {
            $facade = $this->facade(['SECURITY_TOKEN_PROVIDER_DEFAULT_SECRET' => 'file://' . $file]);
            $this->expectException(InvalidConfigurationException::class);
            $facade->generateToken(['sub' => 'account-42']);
        } finally {
            unlink($file);
        }
    }

    public function testRequiresAnAsymmetricAlgorithmForAPemKey(): void
    {
        $pair = openssl_pkey_new(['private_key_type' => OPENSSL_KEYTYPE_RSA, 'private_key_bits' => 2048]);
        $facade = $this->facade(['SECURITY_TOKEN_PROVIDER_DEFAULT_PUBLIC' => openssl_pkey_get_details($pair)['key']]);
        $this->expectException(InvalidConfigurationException::class);
        $this->expectExceptionMessage('asymmetric signing algorithm');
        $facade->decodeToken('unused');
    }

    public function testReportsAnUnsupportedConfiguredAlgorithm(): void
    {
        $facade = $this->facade(['SECURITY_TOKEN_PROVIDER_REALM_ALGORITHM' => 'unknown']);
        $this->expectException(InvalidConfigurationException::class);
        $this->expectExceptionMessage('SECURITY_TOKEN_PROVIDER_REALM_ALGORITHM');
        $facade->decodeToken('unused', 'realm');
    }

    public function testReportsAnIncorrectPassphraseForTheSigningKey(): void
    {
        $pair = openssl_pkey_new(['private_key_type' => OPENSSL_KEYTYPE_RSA, 'private_key_bits' => 2048]);
        self::assertTrue(openssl_pkey_export($pair, $pem, 'key-passphrase'));
        $facade = $this->facade([
            'SECURITY_TOKEN_PROVIDER_REALM_ALGORITHM' => 'RS256',
            'SECURITY_TOKEN_PROVIDER_REALM_SECRET' => $pem,
            'SECURITY_TOKEN_PROVIDER_REALM_PASSPHRASE' => 'incorrect',
        ]);
        $this->expectException(InvalidConfigurationException::class);
        $this->expectExceptionMessage('passphrase');
        $facade->generateToken(['sub' => 'realm-user'], 'realm');
    }

    public function testReportsAnInvalidConfiguredLifetime(): void
    {
        $settings = new DefaultApplicationConfiguration(['SECURITY_TOKEN_PROVIDER_REALM_LIFETIME' => 'tomorrow']);
        $provider = new ProviderConfiguration($settings, 'realm');
        $this->expectException(InvalidConfigurationException::class);
        $this->expectExceptionMessage('SECURITY_TOKEN_PROVIDER_REALM_LIFETIME');
        $provider->getLifetimeDefault();
    }

    private function facade(array $settings): SecurityFacadeInterface
    {
        $file = tempnam(sys_get_temp_dir(), 'micro-security-');
        try {
            $kernel = new Kernel([], [], AppModeEnum::TEST, 'SecurityTest' . bin2hex(random_bytes(8)), $file);
            SecurityBootstrap::register($kernel, new DefaultApplicationConfiguration($settings));
            $kernel->run();

            return $kernel->container()->get(SecurityFacadeInterface::class);
        } finally {
            unlink($file);
        }
    }
}
