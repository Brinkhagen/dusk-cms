<?php

declare(strict_types=1);

namespace Dusk\Extension\Presentation;

use Dusk\Extension\Infrastructure\ReadingTimeState;
use Dusk\Identity\Presentation\AdminController;
use Dusk\Identity\Presentation\AdminSession;
use JsonException;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;
use Symfony\Component\Security\Csrf\CsrfToken;
use Symfony\Component\Security\Csrf\CsrfTokenManagerInterface;
use Throwable;

final readonly class AdminReadingTimeController
{
    private const string SCOPE = 'extension-reading-time';

    public function __construct(
        private AdminSession $session,
        private AuthorizationCheckerInterface $authorization,
        private CsrfTokenManagerInterface $csrf,
        private ReadingTimeState $state,
    ) {
    }

    public function __invoke(Request $request): Response
    {
        try {
            $owner = $this->session->currentAccount($request);
            if ($owner === null || !$this->authorization->isGranted('ROLE_OWNER')) {
                return AdminController::error(403);
            }
            if ($request->getRealMethod() !== 'POST') {
                return new JsonResponse($this->state->current() + [
                    'csrf' => $this->csrf->getToken(self::SCOPE)->getValue(),
                ], headers: AdminController::HEADERS);
            }

            return $this->save($request, $owner);
        } catch (JsonException) {
            return AdminController::error(400);
        } catch (Throwable) {
            return AdminController::error(503);
        }
    }

    private function save(Request $request, string $owner): Response
    {
        $token = $request->headers->get('X-Dusk-CSRF', '') ?? '';
        if (!$this->csrf->isTokenValid(new CsrfToken(self::SCOPE, $token))) {
            return AdminController::error(403);
        }
        $this->csrf->removeToken(self::SCOPE);
        if ($request->getContentTypeFormat() !== 'json') {
            return AdminController::error(400);
        }
        $body = stream_get_contents($request->getContent(true), 1025);
        if ($body === false || strlen($body) > 1024) {
            return AdminController::error(400);
        }
        $input = json_decode($body, true, depth: 3, flags: JSON_THROW_ON_ERROR);
        if (
            !is_array($input) || count($input) !== 2 || !is_int($input['revision'] ?? null)
            || $input['revision'] < 0 || !is_bool($input['enabled'] ?? null)
        ) {
            return AdminController::error(400);
        }

        return $this->state->save($input['revision'], $input['enabled'], $owner)
            ? new Response(null, 204, AdminController::HEADERS)
            : AdminController::error(409);
    }
}
