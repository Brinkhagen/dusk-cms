<?php

declare(strict_types=1);

namespace Dusk\Extension\Presentation;

use DomainException;
use Dusk\Extension\Domain\RestrictedManifest;
use Dusk\Extension\Infrastructure\ReviewedDeployment;
use Dusk\Extension\Infrastructure\ReviewedPhpExtensions;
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

final readonly class AdminReviewedPhpController
{
    private const string SCOPE = 'extension-reviewed-php';

    public function __construct(
        private AdminSession $session,
        private AuthorizationCheckerInterface $authorization,
        private CsrfTokenManagerInterface $csrf,
        private ReviewedPhpExtensions $extensions,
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
                return new JsonResponse($this->extensions->listing() + [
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
                !is_array($input) || count($input) !== 5
                || !array_key_exists('archive', $input) || !array_key_exists('fingerprint', $input)
                || !is_int($revision = $input['revision'] ?? null) || $revision < 0
                || !is_string($id = $input['id'] ?? null) || !RestrictedManifest::validId($id)
                || !is_bool($acknowledged = $input['acknowledged'] ?? null)
                || (($archive = $input['archive']) !== null
                    && (!is_string($archive) || !ReviewedDeployment::isDigest($archive)))
                || (($fingerprint = $input['fingerprint']) !== null
                    && (!is_string($fingerprint) || !ReviewedDeployment::isDigest($fingerprint)))
                || ($archive === null) !== ($fingerprint === null)
            ) {
                return AdminController::error(400);
            }

            return $this->extensions->change($revision, $id, $archive, $fingerprint, $acknowledged, $owner)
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
