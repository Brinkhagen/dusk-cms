<?php

declare(strict_types=1);

namespace Dusk\Identity\Presentation;

use Dusk\Identity\Infrastructure\SessionRegistry;
use Dusk\Installer\Infrastructure\SetupAuthorization;
use Dusk\Shared\Infrastructure\Http\PrivateHttpsSession;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Throwable;

final readonly class AdminBoundary
{
    public function __construct(private string $project, private SetupAuthorization $setup)
    {
    }

    public function __invoke(RequestEvent $event): void
    {
        $request = $event->getRequest();
        $routes = [
            'admin_shell', 'admin_overview', 'admin_login', 'admin_session', 'admin_logout', 'admin_accounts',
            'admin_password',
            'admin_active_sessions',
            'admin_pages', 'admin_page_draft', 'admin_page_publish', 'admin_page_revisions', 'admin_page_trash',
            'admin_posts', 'admin_post_draft', 'admin_post_publish', 'admin_post_revisions', 'admin_post_trash',
            'admin_page_export', 'admin_page_import', 'admin_post_export', 'admin_post_import',
            'admin_wordpress_assessment', 'admin_wordpress_import', 'admin_page_preview', 'admin_post_preview',
            'admin_page_live_preview', 'admin_post_live_preview',
            'admin_standard_themes', 'admin_standard_theme_preview',
            'admin_media', 'admin_media_image', 'admin_site_identity', 'admin_navigation', 'admin_reading_time',
            'admin_extension_packages', 'admin_trusted_reference', 'admin_reviewed_php', 'admin_security_activity',
            'admin_security_status', 'admin_release_integrity', 'admin_public_performance',
            'admin_backups', 'admin_backup_upload', 'admin_backup_recover', 'admin_backup_download',
        ];
        if (!$event->isMainRequest() || !in_array($request->attributes->get('_route'), $routes, true)) {
            return;
        }

        $origin = getenv('DUSK_ADMIN_ORIGIN', true);
        if (!$request->isSecure() || $origin !== $request->getSchemeAndHttpHost()) {
            $event->setResponse(AdminController::error(404));

            return;
        }

        if ($request->getRealMethod() === 'POST' && $request->headers->all('origin') !== [$origin]) {
            $event->setResponse(AdminController::error(403));

            return;
        }

        $demo = getenv('DUSK_DEMO_ID', true);
        if (
            is_string($demo) && preg_match('/\A[a-f0-9]{32}\z/', $demo) === 1
            && in_array($request->attributes->get('_route'), ['admin_trusted_reference', 'admin_reviewed_php'], true)
        ) {
            $event->setResponse(AdminController::error(403));

            return;
        }

        try {
            if ($this->setup->installedAttempt() === null) {
                $event->setResponse(AdminController::error(404));

                return;
            }

            $request->setSession(new PrivateHttpsSession(
                $this->project . '/var/identity/sessions',
                '__Host-DuskAdmin',
                SessionRegistry::IDLE_SECONDS,
            )->create($request));
        } catch (Throwable) {
            $event->setResponse(AdminController::error(503));
        }
    }
}
