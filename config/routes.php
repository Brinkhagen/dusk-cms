<?php

declare(strict_types=1);

use Dusk\Content\Domain\ContentLanguage;
use Dusk\Content\Presentation\AdminPagesController;
use Dusk\Content\Presentation\PublicPageController;
use Dusk\Content\Presentation\PublicSeo;
use Dusk\Extension\Presentation\AdminReviewedPhpController;
use Dusk\Extension\Presentation\AdminPackageController;
use Dusk\Extension\Presentation\AdminReadingTimeController;
use Dusk\Extension\Presentation\AdminTrustedReferenceController;
use Dusk\Identity\Presentation\AdminController;
use Dusk\Identity\Presentation\AdminSecurityActivityController;
use Dusk\Maintenance\Backup\AdminBackupController;
use Dusk\Maintenance\Backup\ScheduledBackupController;
use Dusk\Maintenance\Presentation\AdminPerformanceController;
use Dusk\Maintenance\Presentation\AdminSecurityStatusController;
use Dusk\Maintenance\Presentation\HealthController;
use Dusk\Media\Presentation\AdminMediaController;
use Dusk\Media\Presentation\PublicMediaController;
use Dusk\Theme\Presentation\AdminNavigationController;
use Dusk\Theme\Presentation\AdminSiteIdentityController;
use Dusk\Theme\Presentation\AdminStandardThemesController;
use Symfony\Component\Routing\Loader\Configurator\RoutingConfigurator;

return static function (RoutingConfigurator $routes): void {
    $routes->add('admin_shell', '/admin')->controller(AdminController::class)->methods(['GET']);
    $routes->add('admin_overview', '/admin/overview')->controller(AdminController::class)->methods(['GET']);
    $routes->add('admin_login', '/admin/login')->controller(AdminController::class)->methods(['GET']);
    $routes->add('admin_session', '/admin/session')->controller(AdminController::class)->methods(['GET', 'POST']);
    $routes->add('admin_accounts', '/admin/accounts')->controller(AdminController::class)->methods(['GET', 'POST']);
    $routes->add('admin_password', '/admin/password')->controller(AdminController::class)->methods(['GET', 'POST']);
    $routes->add('admin_active_sessions', '/admin/account/sessions')
        ->controller(AdminController::class)->methods(['GET', 'POST']);
    $routes->add('admin_logout', '/admin/logout')->controller(AdminController::class)->methods(['POST']);
    $routes->add('admin_security_activity', '/admin/security/activity')
        ->controller(AdminSecurityActivityController::class)->methods(['GET']);
    $routes->add('admin_security_status', '/admin/security/status')
        ->controller(AdminSecurityStatusController::class)->methods(['GET']);
    $routes->add('admin_release_integrity', '/admin/security/integrity')
        ->controller(AdminSecurityStatusController::class)->methods(['GET']);
    $routes->add('scheduled_backup', '/jobs/site-backup')
        ->controller(ScheduledBackupController::class)->methods(['POST']);
    $routes->add('admin_backups', '/admin/backups')
        ->controller(AdminBackupController::class)->methods(['GET', 'POST']);
    $routes->add('admin_backup_upload', '/admin/backups/upload')
        ->controller(AdminBackupController::class)->methods(['POST']);
    $routes->add('admin_backup_recover', '/admin/backups/recover')
        ->controller(AdminBackupController::class)->methods(['POST']);
    $routes->add('admin_backup_download', '/admin/backups/{download}')
        ->controller(AdminBackupController::class)
        ->requirements(['download' => '[br]-[0-9]{14}-[a-f0-9]{16}'])->methods(['GET']);
    $routes->add('admin_public_performance', '/admin/performance')
        ->controller(AdminPerformanceController::class)->methods(['GET', 'POST']);
    $routes->add('admin_media', '/admin/media')->controller(AdminMediaController::class)->methods(['GET', 'POST']);
    $routes->add('admin_media_image', '/admin/media/{id}')->controller(AdminMediaController::class)->methods(['GET']);
    $routes->add('admin_standard_themes', '/admin/themes')
        ->controller(AdminStandardThemesController::class)->methods(['GET', 'POST']);
    $routes->add('admin_standard_theme_preview', '/admin/themes/{theme}/preview')
        ->requirements(['theme' => 'brinkhagen\.[a-z-]+'])
        ->controller(AdminStandardThemesController::class)->methods(['GET']);
    $routes->add('admin_site_identity', '/admin/site-identity')
        ->controller(AdminSiteIdentityController::class)->methods(['GET', 'POST']);
    $routes->add('admin_navigation', '/admin/navigation')
        ->controller(AdminNavigationController::class)->methods(['GET', 'POST']);
    $routes->add('admin_extension_packages', '/admin/extensions')
        ->controller(AdminPackageController::class)->methods(['GET', 'POST']);
    $routes->add('admin_reviewed_php', '/admin/extensions/reviewed-php')
        ->controller(AdminReviewedPhpController::class)->methods(['GET', 'POST']);
    $routes->add('admin_trusted_reference', '/admin/extensions/trusted-reference')
        ->controller(AdminTrustedReferenceController::class)->methods(['GET', 'POST']);
    $routes->add('admin_reading_time', '/admin/extensions/reading-time')
        ->controller(AdminReadingTimeController::class)->methods(['GET', 'POST']);
    $routes->add('admin_wordpress_assessment', '/admin/pages/wordpress-assessment')
        ->controller(AdminPagesController::class)->defaults(['kind' => 'page', 'action' => 'wordpress-assessment'])
        ->methods(['POST']);
    $routes->add('admin_wordpress_import', '/admin/pages/wordpress-import')
        ->controller(AdminPagesController::class)->defaults(['kind' => 'page', 'action' => 'wordpress-import'])
        ->methods(['POST']);
    foreach (['page' => 'pages', 'post' => 'posts'] as $kind => $collection) {
        $adminPath = "/admin/$collection";
        $routes->add("admin_$collection", $adminPath)
            ->controller(AdminPagesController::class)->defaults(['kind' => $kind, 'action' => 'list'])
            ->methods(['GET', 'POST']);
        $routes->add('admin_' . $kind . '_import', $adminPath . '/import')
            ->controller(AdminPagesController::class)->defaults(['kind' => $kind, 'action' => 'import'])
            ->methods(['POST']);
        $routes->add("admin_{$kind}_preview", $adminPath . '/{id}/preview')
            ->controller(AdminPagesController::class)->defaults(['kind' => $kind, 'action' => 'preview'])
            ->methods(['GET']);
        $routes->add("admin_{$kind}_live_preview", $adminPath . '/live-preview')
            ->controller(AdminPagesController::class)->defaults(['kind' => $kind, 'action' => 'live-preview'])
            ->methods(['POST']);
        $routes->add('admin_' . $kind . '_export', $adminPath . '/{id}/export')
            ->controller(AdminPagesController::class)->defaults(['kind' => $kind, 'action' => 'export'])
            ->methods(['GET']);
        $actions = ['draft' => '', 'revisions' => '/revisions', 'trash' => '/trash', 'publish' => '/publish'];
        foreach ($actions as $action => $suffix) {
            $routes->add("admin_{$kind}_$action", $adminPath . '/{id}' . $suffix)
                ->controller(AdminPagesController::class)->defaults(['kind' => $kind, 'action' => $action])
                ->methods(in_array($action, ['draft', 'revisions'], true) ? ['GET', 'POST'] : ['POST']);
        }
        foreach (ContentLanguage::cases() as $language) {
            $name = $language === ContentLanguage::English ? "public_$kind" : "public_{$kind}_de";
            $routes->add($name, $language->prefix() . "/$collection/{slug}")
                ->controller(PublicPageController::class)->defaults(['kind' => $kind, 'language' => $language->value])
                ->requirements(['slug' => '(?=.{1,80}$)[a-z0-9]+(?:-[a-z0-9]+)*'])
                ->methods(['GET']);
        }
    }
    $routes->add('public_robots', '/robots.txt')->controller(PublicSeo::class)->methods(['GET']);
    $routes->add('public_sitemap', '/sitemap.xml')->controller(PublicSeo::class)->methods(['GET']);
    $routes->add('public_site_logo', '/site-logo')->controller(PublicMediaController::class)->methods(['GET']);
    $routes->add('public_media', '/media/{id}')->controller(PublicMediaController::class)->methods(['GET']);
    foreach (ContentLanguage::cases() as $language) {
        $suffix = $language === ContentLanguage::English ? '' : '_de';
        $routes->add('public_home' . $suffix, $language->prefix() . '/')
            ->controller(PublicPageController::class)
            ->defaults(['kind' => 'page', 'language' => $language->value])
            ->methods(['GET']);
        $routes->add('public_posts' . $suffix, $language->prefix() . '/posts')
            ->controller(PublicPageController::class)
            ->defaults(['kind' => 'post', 'language' => $language->value])
            ->methods(['GET']);
    }
    $routes->add('maintenance_health', '/health')
        ->controller(HealthController::class)
        ->methods(['GET', 'HEAD']);
};
