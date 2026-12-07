<?php

declare(strict_types=1);

namespace Dusk\Extension\Presentation;

use DomainException;
use Dusk\Extension\Domain\RestrictedCatalog;
use Dusk\Extension\Domain\RestrictedManifest;
use Dusk\Extension\Domain\TrustedPackageRequiresReview;
use Dusk\Extension\Infrastructure\ExtensionRegistry;
use Dusk\Extension\Infrastructure\RestrictedPackageReader;
use Dusk\Identity\Presentation\AdminController;
use Dusk\Identity\Presentation\AdminSession;
use InvalidArgumentException;
use JsonException;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;
use Symfony\Component\Security\Csrf\CsrfToken;
use Symfony\Component\Security\Csrf\CsrfTokenManagerInterface;
use Throwable;

final readonly class AdminPackageController
{
    private const string SCOPE = 'extension-packages';

    public function __construct(
        private AdminSession $session,
        private AuthorizationCheckerInterface $authorization,
        private CsrfTokenManagerInterface $csrf,
        private ExtensionRegistry $registry,
        private RestrictedPackageReader $reader,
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
                return new JsonResponse($this->registry->listing() + [
                    'csrf' => $this->csrf->getToken(self::SCOPE)->getValue(),
                ], headers: AdminController::HEADERS);
            }
            $token = $request->headers->get('X-Dusk-CSRF', '') ?? '';
            if (!$this->csrf->isTokenValid(new CsrfToken(self::SCOPE, $token))) {
                return AdminController::error(403);
            }
            $this->csrf->removeToken(self::SCOPE);
            $changed = $request->getContentTypeFormat() === 'form'
                ? $this->register($request, $owner)
                : $this->change($request, $owner);

            return $changed ? new Response(null, 204, AdminController::HEADERS) : AdminController::error(409);
        } catch (TrustedPackageRequiresReview) {
            return new JsonResponse(['error' => 'trusted_php_requires_review'], 422, AdminController::HEADERS);
        } catch (DomainException $error) {
            return new JsonResponse(['error' => $error->getMessage()], 409, AdminController::HEADERS);
        } catch (InvalidArgumentException | JsonException) {
            return AdminController::error(400);
        } catch (Throwable) {
            return AdminController::error(503);
        }
    }

    private function register(Request $request, string $owner): bool
    {
        $revision = $request->request->all()['revision'] ?? null;
        $archive = $request->files->get('package');
        if (
            !is_string($revision) || preg_match('/\A[0-9]{1,10}\z/', $revision) !== 1
            || !$archive instanceof UploadedFile || !$archive->isValid()
            || count($request->files->all()) !== 1 || count($request->request->all()) !== 1
        ) {
            throw new InvalidArgumentException('Invalid extension registration request.');
        }
        $package = $this->reader->read($archive->getPathname());

        return $this->registry->update(
            (int) $revision,
            $owner,
            $package['manifest']->id,
            'extension.package_registered',
            static fn (RestrictedCatalog $catalog) => $catalog->register($package),
        );
    }

    private function change(Request $request, string $owner): bool
    {
        if ($request->getContentTypeFormat() !== 'json') {
            throw new InvalidArgumentException('Invalid extension lifecycle request.');
        }
        $body = stream_get_contents($request->getContent(true), 2049);
        if ($body === false || strlen($body) > 2048) {
            throw new InvalidArgumentException('Invalid extension lifecycle request size.');
        }
        $input = json_decode($body, true, depth: 4, flags: JSON_THROW_ON_ERROR);
        if (
            !is_array($input) || count($input) !== 5
            || !is_int($revision = $input['revision'] ?? null) || $revision < 0
            || !is_string($id = $input['id'] ?? null) || !RestrictedManifest::validId($id)
            || !is_string($version = $input['version'] ?? null) || !RestrictedManifest::validVersion($version)
            || !is_string($action = $input['action'] ?? null)
            || !in_array($action, ['install', 'activate', 'deactivate', 'uninstall', 'remove'], true)
            || !in_array(
                $grants = $input['grants'] ?? null,
                [[], [RestrictedManifest::CAPABILITY], [RestrictedManifest::THEME_CAPABILITY]],
                true,
            )
        ) {
            throw new InvalidArgumentException('Invalid extension lifecycle data.');
        }

        return $this->registry->update(
            $revision,
            $owner,
            $id,
            'extension.package_' . $action,
            static fn (RestrictedCatalog $catalog) => $catalog->change($id, $version, $action, $grants),
        );
    }
}
