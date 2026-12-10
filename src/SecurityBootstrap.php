<?php

declare(strict_types=1);

namespace Micro\Plugin\Security;

use Micro\Framework\Kernel\Configuration\ApplicationConfigurationInterface;
use Micro\Framework\Kernel\KernelInterface;

final class SecurityBootstrap
{
    public static function register(KernelInterface $kernel, ApplicationConfigurationInterface $configuration): void
    {
        $kernel->loadPlugin(SecurityPlugin::class);
        $container = $kernel->container();
        $plugin = $container->get(SecurityPlugin::class);
        $plugin->setConfiguration(new SecurityPluginConfiguration($configuration));
        $plugin->provideDependencies($container);
    }
}
