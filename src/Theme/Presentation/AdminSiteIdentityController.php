<?php

declare(strict_types=1);

namespace Dusk\Theme\Presentation;

use Dusk\Identity\Presentation\AdminController;
use Dusk\Identity\Presentation\AdminSession;
use Dusk\Media\Infrastructure\MediaLibrary;
use Dusk\Theme\Domain\SiteAppearance;
use Dusk\Theme\Infrastructure\SiteIdentity;
use InvalidArgumentException;
use JsonException;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;
use Symfony\Component\Security\Csrf\CsrfToken;
use Symfony\Component\Security\Csrf\CsrfTokenManagerInterface;
use Throwable;

final readonly class AdminSiteIdentityController
{
    private const string SCOPE = 'site-identity';

    public function __construct(
        private AdminSession $session,
        private AuthorizationCheckerInterface $authorization,
        private CsrfTokenManagerInterface $csrf,
        private SiteIdentity $identity,
        private MediaLibrary $media,
    ) {
    }

    public function __invoke(Request $request): Response
    {
        try {
            if ($this->session->currentAccount($request) === null || !$this->authorization->isGranted('ROLE_OWNER')) {
                return AdminController::error(403);
            }
            if ($request->getRealMethod() !== 'POST') {
                return new JsonResponse($this->identity->current() + [
                    'media' => array_slice($this->media->list(''), 0, 50),
                    'csrf' => $this->csrf->getToken(self::SCOPE)->getValue(),
                ], headers: AdminController::HEADERS);
            }
            $token = $request->headers->get('X-Dusk-CSRF', '') ?? '';
            if (!$this->csrf->isTokenValid(new CsrfToken(self::SCOPE, $token))) {
                return AdminController::error(403);
            }
            $this->csrf->removeToken(self::SCOPE);
            $body = stream_get_contents($request->getContent(true), 4097);
            if ($request->getContentTypeFormat() !== 'json' || $body === false || strlen($body) > 4096) {
                return AdminController::error(400);
            }
            $data = json_decode($body, true, depth: 4, flags: JSON_THROW_ON_ERROR);
            if (
                !is_array($data) || count($data) !== 2
                || !is_int($revision = $data['revision'] ?? null) || $revision < 0
            ) {
                return AdminController::error(400);
            }
            $appearance = SiteAppearance::parse($data['appearance'] ?? null);
            if ($appearance->logo !== null && $this->media->image($appearance->logo) === null) {
                return AdminController::error(400);
            }

            return $this->identity->save($revision, $appearance)
                ? new Response(null, 204, AdminController::HEADERS)
                : AdminController::error(409);
        } catch (InvalidArgumentException | JsonException) {
            return AdminController::error(400);
        } catch (Throwable) {
            return AdminController::error(503);
        }
    }
}
