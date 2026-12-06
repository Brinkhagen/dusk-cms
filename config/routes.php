<?php

declare(strict_types=1);

use Dusk\Content\Presentation\AdminPagesController;
use Dusk\Content\Presentation\PublicPageController;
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
    $routes->add('admin_pages', '/admin/pages')->controller(AdminPagesController::class)->methods(['GET', 'POST']);
    $routes->add('admin_page_draft', '/admin/pages/{id}')
        ->controller(AdminPagesController::class)
        ->methods(['GET', 'POST']);
    $routes->add('admin_page_revisions', '/admin/pages/{id}/revisions')
        ->controller(AdminPagesController::class)
        ->methods(['GET', 'POST']);
    $routes->add('admin_page_trash', '/admin/pages/{id}/trash')
        ->controller(AdminPagesController::class)
        ->methods(['POST']);
    $routes->add('admin_page_publish', '/admin/pages/{id}/publish')
        ->controller(AdminPagesController::class)
        ->methods(['POST']);
    $routes->add('public_page', '/pages/{slug}')
        ->controller(PublicPageController::class)
        ->requirements(['slug' => '(?=.{1,80}$)[a-z0-9]+(?:-[a-z0-9]+)*'])
        ->methods(['GET']);
    $routes->add('maintenance_health', '/health')
        ->controller(HealthController::class)
        ->methods(['GET', 'HEAD']);
};
