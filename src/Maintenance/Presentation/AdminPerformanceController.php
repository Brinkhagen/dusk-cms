<?php

declare(strict_types=1);

namespace Dusk\Maintenance\Presentation;

use Dusk\Identity\Presentation\AdminController;
use Dusk\Identity\Presentation\AdminSession;
use Dusk\Maintenance\Domain\PerformanceOptions;
use Dusk\Maintenance\Infrastructure\PerformanceSettings;
use InvalidArgumentException;
use JsonException;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;
use Symfony\Component\Security\Csrf\CsrfToken;
use Symfony\Component\Security\Csrf\CsrfTokenManagerInterface;
use Throwable;

final readonly class AdminPerformanceController
{
    private const string SCOPE = 'public-performance';

    public function __construct(
        private AdminSession $session,
        private AuthorizationCheckerInterface $authorization,
        private CsrfTokenManagerInterface $csrf,
        private PerformanceSettings $settings,
    ) {
    }

    public function __invoke(Request $request): Response
    {
        try {
            if ($this->session->currentAccount($request) === null || !$this->authorization->isGranted('ROLE_OWNER')) {
                return AdminController::error(403);
            }
            if ($request->getRealMethod() !== 'POST') {
                return new JsonResponse([
                    'options' => $this->settings->current(),
                    'csrf' => $this->csrf->getToken(self::SCOPE)->getValue(),
                ], headers: AdminController::HEADERS);
            }
            $token = $request->headers->get('X-Dusk-CSRF', '') ?? '';
            if (!$this->csrf->isTokenValid(new CsrfToken(self::SCOPE, $token))) {
                return AdminController::error(403);
            }
            $this->csrf->removeToken(self::SCOPE);
            $body = stream_get_contents($request->getContent(true), 1025);
            if ($request->getContentTypeFormat() !== 'json' || !is_string($body) || strlen($body) > 1024) {
                return AdminController::error(400);
            }
            $options = PerformanceOptions::read(json_decode($body, true, depth: 3, flags: JSON_THROW_ON_ERROR));

            return $this->settings->save($options)
                ? new Response(null, 204, AdminController::HEADERS)
                : AdminController::error(409);
        } catch (InvalidArgumentException | JsonException) {
            return AdminController::error(400);
        } catch (Throwable) {
            return AdminController::error(503);
        }
    }
}
