# Micro Security

## Подключение к Micro 1.7

Приложение устанавливает `micro/kernel:1.7.0`, `micro/kernel-boot-configuration:^1.6` и `micro/kernel-boot-dependency:^1.6`. Security использует контейнер этого ядра. Вызовите `SecurityBootstrap::register()` один раз до `run()`, пока в контейнер можно добавить фасад. Этот вызов загружает и настраивает `SecurityPlugin`.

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
// $realmJwt — подписанный токен, полученный от realm.
$realmClaims = $security->decodeToken($realmJwt, 'realm')->getParameters();
```

Подготовьте доступный для записи каталог `var/proxy` для файла прокси ядра. Для `APP_JWT_SECRET` сохраните один случайно сгенерированный секрет в хранилище приложения. Для HS256 с JWT 7.x требуется минимум 32 байта. Для RS256 используйте пару RSA от 2048 бит. `PUBLIC` задаёт ключ проверки, `SECRET` — закрытый ключ для выпуска токена, `PASSPHRASE` — пароль зашифрованного закрытого ключа. Приложению, которое только читает токены realm, достаточно открытого ключа.

Истечение срока действия и неверная подпись прерывают `decodeToken()` с `ExpiredException` и `SignatureInvalidException` из `Firebase\JWT` соответственно.

## Проверка

Тестовое приложение закрепляет ядро 1.7.0 и JWT 7.x. Выполните команды из корня репозитория на PHP 8.4.

```sh
composer validate --strict
composer --working-dir=tests install
composer --working-dir=tests test
```
