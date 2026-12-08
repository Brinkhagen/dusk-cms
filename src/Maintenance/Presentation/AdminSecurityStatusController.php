<?php

declare(strict_types=1);

namespace Dusk\Maintenance\Presentation;

use Dusk\Audit\Infrastructure\RecentSecurityEvents;
use Dusk\Identity\Presentation\AdminController;
use Dusk\Identity\Presentation\AdminSession;
use Dusk\Maintenance\Infrastructure\ReleaseIntegrity;
use Dusk\Shared\Infrastructure\Http\PrivateRequestRateLimit;
use Dusk\Shared\Infrastructure\Platform\RuntimeRequirements;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;
use Throwable;

final readonly class AdminSecurityStatusController
{
    public function __construct(
        private AdminSession $session,
        private AuthorizationCheckerInterface $authorization,
        private RecentSecurityEvents $audit,
        private ReleaseIntegrity $integrity,
        private string $project,
        private bool $debug,
    ) {
    }

    public function __invoke(Request $request): Response
    {
        try {
            if ($this->session->currentAccount($request) === null || !$this->authorization->isGranted('ROLE_OWNER')) {
                return AdminController::error(403);
            }
            if ($request->attributes->get('_route') === 'admin_release_integrity') {
                $limit = new PrivateRequestRateLimit($this->project . '/var/identity/rate-limits', 'release-integrity');
                if (!$limit->accepts($request)) {
                    return AdminController::error(429);
                }
                // Release the session lock before reading release files.
                $request->getSession()->save();

                return new JsonResponse($this->integrity->check(), headers: AdminController::HEADERS);
            }

            return new JsonResponse(['checks' => [
                'runtime' => RuntimeRequirements::current() === [],
                'https' => $request->isSecure(),
                'sessionPolicy' => ini_get('session.cookie_secure') === '1'
                    && ini_get('session.cookie_httponly') === '1' && ini_get('session.cookie_samesite') === 'Strict'
                    && ini_get('session.use_strict_mode') === '1',
                'rateLimitStorage' => $this->privateStorage($this->project . '/var/identity/rate-limits'),
                'documentRoot' => realpath($request->server->getString('DOCUMENT_ROOT')) === $this->project . '/public',
                'debugDisabled' => !$this->debug && !filter_var(ini_get('display_errors'), FILTER_VALIDATE_BOOLEAN)
                    && strtolower((string) ini_get('display_errors')) !== 'stderr',
                'auditReadable' => $this->auditReadable(),
            ]], headers: AdminController::HEADERS);
        } catch (Throwable) {
            return AdminController::error(503);
        }
    }

    private function privateStorage(string $path): bool
    {
        return realpath($path) === $path && is_dir($path) && is_writable($path)
            && ((int) fileperms($path) & 0777) === 0700;
    }

    private function auditReadable(): bool
    {
        try {
            $this->audit->recent();

            return true;
        } catch (Throwable) {
            return false;
        }
    }
}
