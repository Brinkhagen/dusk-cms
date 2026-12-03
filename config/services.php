<?php

declare(strict_types=1);

use Dusk\Maintenance\Presentation\HealthController;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;

return static function (ContainerConfigurator $container): void {
    $container->extension('framework', [
        'http_method_override' => false,
        'allowed_http_method_override' => [],
        'handle_all_throwables' => true,
        'php_errors' => ['log' => true],
        'router' => ['utf8' => true],
    ]);

    $container->services()
        ->set(HealthController::class)
        ->tag('controller.service_arguments');
};
