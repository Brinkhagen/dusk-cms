<?php

declare(strict_types=1);

use Doctrine\DBAL\Connection;
use Dusk\Identity\Presentation\AdminController;
use Dusk\Maintenance\Presentation\HealthController;
use Dusk\Shared\Infrastructure\Database\DatabaseConfig;
use Dusk\Shared\Infrastructure\Database\DatabaseConfigFile;
use Dusk\Shared\Infrastructure\Database\DatabaseConnection;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;

use function Symfony\Component\DependencyInjection\Loader\Configurator\service;

return static function (ContainerConfigurator $container): void {
    $container->extension('framework', [
        'http_method_override' => false,
        'allowed_http_method_override' => [],
        'handle_all_throwables' => true,
        'php_errors' => ['log' => true],
        'router' => ['utf8' => true],
    ]);

    $container->services()
        ->set(DatabaseConfigFile::class)
        ->args(['%kernel.project_dir%']);

    $container->services()
        ->set(DatabaseConfig::class)
        ->factory([service(DatabaseConfigFile::class), 'resolve']);

    $container->services()
        ->set(Connection::class)
        ->factory([DatabaseConnection::class, 'open'])
        ->args([service(DatabaseConfig::class)]);

    $container->services()
        ->set(AdminController::class)
        ->args(['%kernel.project_dir%', service('request_stack'), service(DatabaseConfigFile::class)])
        ->tag('controller.service_arguments');

    $container->services()
        ->set(HealthController::class)
        ->tag('controller.service_arguments');
};
