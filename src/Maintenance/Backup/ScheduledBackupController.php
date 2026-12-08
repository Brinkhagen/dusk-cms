<?php

declare(strict_types=1);

namespace Dusk\Maintenance\Backup;

use Dusk\Identity\Presentation\AdminController;
use Dusk\Installer\Infrastructure\SetupAuthorization;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

final readonly class ScheduledBackupController
{
    public function __construct(
        private BackupSchedule $schedule,
        private RecoveryLock $lock,
        private SetupAuthorization $setup,
    ) {
    }

    public function __invoke(Request $request): Response
    {
        try {
            $token = $request->headers->get('Authorization', '') ?? '';
            if (
                !$request->isSecure() || getenv('DUSK_ADMIN_ORIGIN', true) !== $request->getSchemeAndHttpHost()
                || $this->setup->installedAttempt() === null || !$this->schedule->accepts($token)
            ) {
                return AdminController::error(403);
            }
            if (!$this->lock->exclusive()) {
                return AdminController::error(409);
            }

            return $this->schedule->run($token) ? new Response(null, 204, AdminController::HEADERS)
                : AdminController::error(403);
        } catch (Throwable) {
            return AdminController::error(503);
        }
    }
}
