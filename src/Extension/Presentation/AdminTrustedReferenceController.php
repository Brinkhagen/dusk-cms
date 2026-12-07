<?php

declare(strict_types=1);

namespace Dusk\Extension\Presentation;

use DomainException;
use Dusk\Extension\Infrastructure\TrustedReference;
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

final readonly class AdminTrustedReferenceController
{
    private const string SCOPE = 'extension-trusted-reference';

    public function __construct(
        private AdminSession $session,
        private AuthorizationCheckerInterface $authorization,
        private CsrfTokenManagerInterface $csrf,
        private TrustedReference $reference,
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
                return new JsonResponse($this->reference->current() + [
                    'csrf' => $this->csrf->getToken(self::SCOPE)->getValue(),
                ], headers: AdminController::HEADERS);
            }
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
                !is_array($input) || count($input) !== 3 || !array_key_exists('approval', $input)
                || !is_int($revision = $input['revision'] ?? null) || $revision < 0
                || !is_bool($acknowledged = $input['acknowledged'] ?? null)
                || (($approval = $input['approval']) !== null
                    && (!is_string($approval) || preg_match('/\A[0-9a-f]{64}\z/', $approval) !== 1))
            ) {
                return AdminController::error(400);
            }

            return $this->reference->change($revision, $approval, $acknowledged, $owner)
                ? new Response(null, 204, AdminController::HEADERS)
                : AdminController::error(409);
        } catch (DomainException) {
            return AdminController::error(409);
        } catch (JsonException) {
            return AdminController::error(400);
        } catch (Throwable) {
            return AdminController::error(503);
        }
    }
}
