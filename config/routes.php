<?php

declare(strict_types=1);

use Dusk\Maintenance\Presentation\HealthController;
use Symfony\Component\Routing\Loader\Configurator\RoutingConfigurator;

return static function (RoutingConfigurator $routes): void {
    $routes->add('maintenance_health', '/health')
        ->controller(HealthController::class)
        ->methods(['GET', 'HEAD']);
};
