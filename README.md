# Micro Security

## Registering Security on Micro 1.7

Install `micro/kernel:1.7.0`, `micro/kernel-boot-configuration:^1.6`, and `micro/kernel-boot-dependency:^1.6` in the application. Call `SecurityBootstrap::register()` once before `run()` to configure the plugin and register its facade in the kernel's container.

```php
use Micro\Framework\Kernel\AppModeEnum;
use Micro\Framework\Kernel\Configuration\DefaultApplicationConfiguration;
use Micro\Framework\Kernel\Kernel;
use Micro\Plugin\Security\Facade\SecurityFacadeInterface;
use Micro\Plugin\Security\SecurityBootstrap;

$configuration = new DefaultApplicationConfiguration([
    'SECURITY_TOKEN_PROVIDER_DEFAULT_SECRET' => getenv('APP_JWT_SECRET'),
    'SECURITY_TOKEN_PROVIDER_REALM_ALGORITHM' => 'RS256',
    'SECURITY_TOKEN_PROVIDER_REALM_PUBLIC' => 'file:///run/secrets/realm-public.pem',
]);
$kernel = new Kernel([], [], AppModeEnum::PROD);
SecurityBootstrap::register($kernel, $configuration);
$kernel->run();

$security = $kernel->container()->get(SecurityFacadeInterface::class);
$jwt = $security->generateToken(['sub' => 'account-42', 'exp' => time() + 300])->getSource();
$claims = $security->decodeToken($jwt)->getParameters();
// $realmJwt is a signed token received from the realm.
$realmClaims = $security->decodeToken($realmJwt, 'realm')->getParameters();
```

Give the kernel write access to `var/proxy`. Generate a random `APP_JWT_SECRET` once and store it in the application's secret store. HS256 uses one shared secret and JWT 7.x requires at least 32 bytes.

For RS256, use an RSA key pair of at least 2048 bits. The signer reads the private key from `SECRET` and the optional password from `PASSPHRASE`. The verifier reads the public key from `PUBLIC`. An application that only verifies tokens issued by a realm needs only the realm's public key.

A missing required key raises Micro's `InvalidConfigurationException` with the setting name. When `decodeToken()` rejects an expired token or an invalid signature, it propagates `Firebase\JWT\ExpiredException` or `Firebase\JWT\SignatureInvalidException`, respectively.

## Testing

The test application requires Micro 1.7.0 and JWT 7.x. Run these commands from the repository root on PHP 8.4.

```sh
composer validate --strict
composer --working-dir=tests install
composer --working-dir=tests test
```
