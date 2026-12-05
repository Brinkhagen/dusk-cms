<?php

declare(strict_types=1);

use Dusk\Identity\Presentation\AdminController;
use Dusk\Maintenance\Presentation\HealthController;
use Symfony\Component\Routing\Loader\Configurator\RoutingConfigurator;

return static function (RoutingConfigurator $routes): void {
    $routes->add('admin_shell', '/admin')->controller(AdminController::class)->methods(['GET']);
    $routes->add('admin_login', '/admin/login')->controller(AdminController::class)->methods(['GET']);
    $routes->add('admin_session', '/admin/session')->controller(AdminController::class)->methods(['GET', 'POST']);
    $routes->add('admin_accounts', '/admin/accounts')->controller(AdminController::class)->methods(['GET', 'POST']);
    $routes->add('admin_password', '/admin/password')->controller(AdminController::class)->methods(['GET', 'POST']);
    $routes->add('admin_logout', '/admin/logout')->controller(AdminController::class)->methods(['POST']);
    $routes->add('maintenance_health', '/health')
        ->controller(HealthController::class)
        ->methods(['GET', 'HEAD']);
};
