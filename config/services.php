<?php

declare(strict_types=1);

use Doctrine\DBAL\Connection;
use Dusk\Audit\Infrastructure\RecentSecurityEvents;
use Dusk\Content\Infrastructure\Pages;
use Dusk\Content\Infrastructure\PortableMedia;
use Dusk\Content\Presentation\AdminPagesController;
use Dusk\Content\Presentation\PublicPageController;
use Dusk\Content\Presentation\PublicResponsePerformance;
use Dusk\Content\Presentation\PublicSeo;
use Dusk\Extension\Infrastructure\ExtensionRegistry;
use Dusk\Extension\Infrastructure\ReadingTimeExtension;
use Dusk\Extension\Infrastructure\ReadingTimeState;
use Dusk\Extension\Infrastructure\RestrictedPackageReader;
use Dusk\Extension\Infrastructure\ReviewedDeployment;
use Dusk\Extension\Infrastructure\ReviewedPhpExtensions;
use Dusk\Extension\Infrastructure\TrustedReference;
use Dusk\Extension\Presentation\AdminReviewedPhpController;
use Dusk\Extension\Presentation\AdminPackageController;
use Dusk\Extension\Presentation\AdminReadingTimeController;
use Dusk\Extension\Presentation\AdminTrustedReferenceController;
use Dusk\Identity\Infrastructure\AccountManagement;
use Dusk\Identity\Infrastructure\OwnerAuthenticator;
use Dusk\Identity\Infrastructure\OwnerCredentials;
use Dusk\Identity\Infrastructure\OwnerProvider;
use Dusk\Identity\Infrastructure\SessionRegistry;
use Dusk\Identity\Presentation\AdminBoundary;
use Dusk\Identity\Presentation\AdminController;
use Dusk\Identity\Presentation\AdminSecurityActivityController;
use Dusk\Identity\Presentation\AdminSession;
use Dusk\Installer\Infrastructure\SetupAuthorization;
use Dusk\Kernel\SafeDiagnosticLogger;
use Dusk\Maintenance\Backup\AdminBackupController;
use Dusk\Maintenance\Backup\BackupService;
use Dusk\Maintenance\Backup\BackupSchedule;
use Dusk\Maintenance\Backup\BackupVault;
use Dusk\Maintenance\Backup\RecoveryLock;
use Dusk\Maintenance\Backup\ScheduledBackupController;
use Dusk\Maintenance\Backup\SiteSnapshot;
use Dusk\Maintenance\Infrastructure\PerformanceSettings;
use Dusk\Maintenance\Infrastructure\PublicHtmlCache;
use Dusk\Maintenance\Presentation\AdminPerformanceController;
use Dusk\Maintenance\Infrastructure\ReleaseIntegrity;
use Dusk\Maintenance\Presentation\AdminSecurityStatusController;
use Dusk\Maintenance\Presentation\HealthController;
use Dusk\Media\Infrastructure\MediaLibrary;
use Dusk\Media\Presentation\AdminMediaController;
use Dusk\Media\Presentation\PublicMediaController;
use Dusk\Shared\Infrastructure\Database\DatabaseConfig;
use Dusk\Shared\Infrastructure\Database\DatabaseConfigFile;
use Dusk\Shared\Infrastructure\Database\DatabaseConnection;
use Dusk\Theme\Infrastructure\Navigation;
use Dusk\Theme\Infrastructure\SiteIdentity;
use Dusk\Theme\Infrastructure\StandardThemeSettings;
use Dusk\Theme\Presentation\AdminNavigationController;
use Dusk\Theme\Presentation\AdminSiteIdentityController;
use Dusk\Theme\Presentation\AdminStandardThemesController;
use Dusk\Theme\Presentation\DefaultTheme;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;

use function Symfony\Component\DependencyInjection\Loader\Configurator\service;

return static function (ContainerConfigurator $container): void {
    $container->extension('framework', [
        'http_method_override' => false,
        'allowed_http_method_override' => [],
        'handle_all_throwables' => true,
        'php_errors' => ['log' => true],
        'router' => ['utf8' => true],
        'session' => ['cookie_samesite' => 'strict', 'cookie_secure' => true, 'cookie_httponly' => true],
        'csrf_protection' => true,
    ]);

    $container->services()
        ->set('logger', SafeDiagnosticLogger::class);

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

    $container->extension('security', [
        // The owner authenticator checks that session invalidation succeeds before granting access.
        'session_fixation_strategy' => 'none',
        'providers' => ['installed_owner' => ['id' => OwnerProvider::class]],
        'firewalls' => [
            'admin' => [
                'pattern' => '^/admin(?:/|$)',
                'provider' => 'installed_owner',
                'custom_authenticators' => [OwnerAuthenticator::class],
                'lazy' => true,
            ],
        ],
    ]);

    $container->services()
        ->set(SetupAuthorization::class)
        ->args(['%kernel.project_dir%/var/setup']);

    $container->services()
        ->set(OwnerCredentials::class)
        ->args([service(SetupAuthorization::class)]);

    $container->services()
        ->set(OwnerProvider::class)
        ->args([service(OwnerCredentials::class), service(DatabaseConfigFile::class)]);

    $container->services()
        ->set(OwnerAuthenticator::class)
        ->args([
            service(OwnerCredentials::class),
            service(DatabaseConfigFile::class),
            service('security.csrf.token_manager'),
            service('security.token_storage'),
            '%kernel.project_dir%/var/identity/rate-limits',
            service(SessionRegistry::class),
        ]);

    $container->services()
        ->set(AdminBoundary::class)
        ->args(['%kernel.project_dir%', service(SetupAuthorization::class)])
        ->tag('kernel.event_listener', ['event' => 'kernel.request', 'priority' => 16]);

    $container->services()
        ->set(AccountManagement::class)
        ->args([service(DatabaseConfigFile::class)]);

    $container->services()
        ->set(SessionRegistry::class)
        ->args([service(DatabaseConfigFile::class)]);
    $container->services()
        ->set(AdminSession::class)
        ->args([
            service('security.token_storage'),
            service('security.authorization_checker'),
            service(SessionRegistry::class),
        ]);
    $container->services()
        ->set(AdminController::class)
        ->args([
            '%kernel.project_dir%',
            service('security.token_storage'),
            service('security.authorization_checker'),
            service('security.csrf.token_manager'),
            service(AccountManagement::class),
            service(AdminSession::class),
            service(SessionRegistry::class),
            service(Pages::class),
        ])
        ->tag('controller.service_arguments');

    $container->services()
        ->set(Pages::class)
        ->args([service(DatabaseConfigFile::class)]);
    $container->services()->set(PortableMedia::class)->args([service(MediaLibrary::class)]);
    $container->services()
        ->set(AdminPagesController::class)
        ->args([
            service(AdminSession::class),
            service('security.csrf.token_manager'),
            service(Pages::class),
            service(PortableMedia::class),
            service(MediaLibrary::class),
            service(DefaultTheme::class),
        ])
        ->tag('controller.service_arguments');
    $container->services()
        ->set(Navigation::class)
        ->args([service(DatabaseConfigFile::class)]);
    $container->services()->set(StandardThemeSettings::class)->args([service(DatabaseConfigFile::class)]);
    $container->services()->set(AdminStandardThemesController::class)->args([
        service(AdminSession::class),
        service('security.authorization_checker'),
        service('security.csrf.token_manager'),
        service(StandardThemeSettings::class),
        service(SiteIdentity::class),
        service(DefaultTheme::class),
        service(Pages::class),
        service(SetupAuthorization::class),
    ])->tag('controller.service_arguments');
    $container->services()->set(SiteIdentity::class)->args([service(DatabaseConfigFile::class)]);
    $container->services()->set(AdminSiteIdentityController::class)->args([
        service(AdminSession::class),
        service('security.authorization_checker'),
        service('security.csrf.token_manager'),
        service(SiteIdentity::class),
        service(MediaLibrary::class),
    ])->tag('controller.service_arguments');

    $container->services()
        ->set(DefaultTheme::class)
        ->args([
            service(Navigation::class),
            service(Pages::class),
            service(ExtensionRegistry::class),
            service(TrustedReference::class),
            service(ReviewedPhpExtensions::class),
            service(SiteIdentity::class),
            service(StandardThemeSettings::class),
            '%kernel.cache_dir%',
            service(PublicHtmlCache::class),
        ]);
    $container->services()
        ->set(AdminNavigationController::class)
        ->args([service(AdminSession::class), service('security.csrf.token_manager'), service(Navigation::class)])
        ->tag('controller.service_arguments');
    $container->services()->set(RecoveryLock::class)
        ->args(['%kernel.project_dir%'])
        ->tag('kernel.event_listener', ['event' => 'kernel.request', 'method' => 'enter', 'priority' => 28])
        ->tag('kernel.event_listener', ['event' => 'kernel.finish_request', 'method' => 'leave', 'priority' => -32]);
    $container->services()->set(BackupVault::class)->args(['%kernel.project_dir%']);
    $container->services()->set(SiteSnapshot::class)
        ->args([service(DatabaseConfigFile::class), service(SetupAuthorization::class), '%kernel.project_dir%']);
    $container->services()->set(BackupService::class)
        ->args([service(BackupVault::class), service(SiteSnapshot::class)]);
    $container->services()->set(BackupSchedule::class)
        ->args(['%kernel.project_dir%', service(BackupService::class)]);
    $container->services()->set(ScheduledBackupController::class)
        ->args([service(BackupSchedule::class), service(RecoveryLock::class), service(SetupAuthorization::class)])
        ->tag('controller.service_arguments');
    $container->services()->set(AdminBackupController::class)
        ->args([
            service(AdminSession::class),
            service('security.authorization_checker'),
            service('security.csrf.token_manager'),
            service(RecoveryLock::class),
            service(BackupVault::class),
            service(BackupService::class),
            service(BackupSchedule::class),
            service(OwnerCredentials::class),
            service(DatabaseConfigFile::class),
            '%kernel.project_dir%',
        ])
        ->tag('controller.service_arguments');

    $container->services()->set(PerformanceSettings::class)->args(['%kernel.project_dir%']);
    $container->services()->set(PublicHtmlCache::class)->args(['%kernel.cache_dir%']);
    $container->services()->set(PublicResponsePerformance::class);
    $container->services()
        ->set(AdminPerformanceController::class)
        ->args([
            service(AdminSession::class),
            service('security.authorization_checker'),
            service('security.csrf.token_manager'),
            service(PerformanceSettings::class),
        ])
        ->tag('controller.service_arguments');
    $container->services()->set(PublicSeo::class)->args([service(Pages::class)])
        ->tag('controller.service_arguments');
    $container->services()
        ->set(PublicPageController::class)
        ->args([
            service(Pages::class),
            service(DefaultTheme::class),
            service(ReadingTimeState::class),
            service(ReadingTimeExtension::class),
            service(PublicSeo::class),
            service(PublicResponsePerformance::class),
            service(PerformanceSettings::class),
        ])
        ->tag('controller.service_arguments');

    $container->services()->set(RestrictedPackageReader::class);
    $container->services()->set(RecentSecurityEvents::class)->args([service(DatabaseConfigFile::class)]);
    $container->services()->set(AdminSecurityActivityController::class)
        ->args([
            service(AdminSession::class),
            service('security.authorization_checker'),
            service(RecentSecurityEvents::class),
        ])->tag('controller.service_arguments');

    $container->services()->set(ReleaseIntegrity::class)->args(['%kernel.project_dir%']);
    $container->services()->set(AdminSecurityStatusController::class)
        ->args([
            service(AdminSession::class),
            service('security.authorization_checker'),
            service(RecentSecurityEvents::class),
            service(ReleaseIntegrity::class),
            '%kernel.project_dir%',
            '%kernel.debug%',
        ])->tag('controller.service_arguments');

    $container->services()->set(ExtensionRegistry::class)
        ->args([service(DatabaseConfigFile::class)]);
    $container->services()->set(AdminPackageController::class)
        ->args([
            service(AdminSession::class),
            service('security.authorization_checker'),
            service('security.csrf.token_manager'),
            service(ExtensionRegistry::class),
            service(RestrictedPackageReader::class),
        ])
        ->tag('controller.service_arguments');

    $container->services()->set(ReviewedDeployment::class)
        ->args(['%kernel.project_dir%/src/Extension/Reviewed']);
    $container->services()->set(ReviewedPhpExtensions::class)
        ->args([service(DatabaseConfigFile::class), service(ReviewedDeployment::class)]);
    $container->services()->set(AdminReviewedPhpController::class)
        ->args([
            service(AdminSession::class),
            service('security.authorization_checker'),
            service('security.csrf.token_manager'),
            service(ReviewedPhpExtensions::class),
        ])->tag('controller.service_arguments');

    $container->services()->set(TrustedReference::class)
        ->args([service(DatabaseConfigFile::class)]);
    $container->services()->set(AdminTrustedReferenceController::class)
        ->args([
            service(AdminSession::class),
            service('security.authorization_checker'),
            service('security.csrf.token_manager'),
            service(TrustedReference::class),
        ])
        ->tag('controller.service_arguments');

    $container->services()->set(ReadingTimeExtension::class);
    $container->services()
        ->set(ReadingTimeState::class)
        ->args([service(DatabaseConfigFile::class)]);
    $container->services()
        ->set(AdminReadingTimeController::class)
        ->args([
            service(AdminSession::class),
            service('security.authorization_checker'),
            service('security.csrf.token_manager'),
            service(ReadingTimeState::class),
        ])
        ->tag('controller.service_arguments');

    $container->services()
        ->set(MediaLibrary::class)
        ->args(['%kernel.project_dir%', service(DatabaseConfigFile::class)]);
    $container->services()
        ->set(AdminMediaController::class)
        ->args([service(AdminSession::class), service('security.csrf.token_manager'), service(MediaLibrary::class)])
        ->tag('controller.service_arguments');
    $container->services()
        ->set(PublicMediaController::class)
        ->args([service(MediaLibrary::class), service(SiteIdentity::class)])
        ->tag('controller.service_arguments');
    $container->services()
        ->set(HealthController::class)
        ->tag('controller.service_arguments');
};
