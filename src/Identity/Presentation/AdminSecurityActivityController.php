<?php

declare(strict_types=1);

namespace Dusk\Identity\Presentation;

use Dusk\Audit\Infrastructure\RecentSecurityEvents;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;
use Throwable;

final readonly class AdminSecurityActivityController
{
    public function __construct(
        private AdminSession $session,
        private AuthorizationCheckerInterface $authorization,
        private RecentSecurityEvents $events,
    ) {
    }

    public function __invoke(Request $request): Response
    {
        try {
            if ($this->session->currentAccount($request) === null || !$this->authorization->isGranted('ROLE_OWNER')) {
                return AdminController::error(403);
            }

            return new JsonResponse(['events' => $this->events->recent()], headers: AdminController::HEADERS);
        } catch (Throwable) {
            return AdminController::error(503);
        }
    }
}
