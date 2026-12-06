<?php

declare(strict_types=1);

namespace Dusk\Media\Presentation;

use Dusk\Identity\Presentation\AdminController;
use Dusk\Identity\Presentation\AdminSession;
use Dusk\Media\Infrastructure\MediaLibrary;
use InvalidArgumentException;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Security\Csrf\CsrfToken;
use Symfony\Component\Security\Csrf\CsrfTokenManagerInterface;
use Symfony\Component\Uid\Uuid;
use Throwable;

final readonly class AdminMediaController
{
    private const string SCOPE = 'media-library';

    public function __construct(
        private AdminSession $session,
        private CsrfTokenManagerInterface $csrf,
        private MediaLibrary $library,
    ) {
    }

    public function __invoke(Request $request, ?string $id = null): Response
    {
        try {
            $actor = $this->session->currentAccount($request);
            if ($actor === null) {
                return AdminController::error(403);
            }
            if ($request->getRealMethod() === 'POST') {
                return $this->upload($request, $actor);
            }

            return $id === null ? $this->index($request) : $this->image($id);
        } catch (InvalidArgumentException) {
            return AdminController::error(400);
        } catch (Throwable) {
            return AdminController::error(503);
        }
    }

    private function upload(Request $request, string $actor): Response
    {
        $token = $request->headers->get('X-Dusk-CSRF', '');
        if (!$this->csrf->isTokenValid(new CsrfToken(self::SCOPE, $token ?? ''))) {
            return AdminController::error(403);
        }
        $this->csrf->removeToken(self::SCOPE);
        $upload = $request->files->get('image');
        $alt = $request->request->all()['alt'] ?? '';
        if (!$upload instanceof UploadedFile || !is_string($alt)) {
            return AdminController::error(400);
        }

        return new JsonResponse([
            'id' => $this->library->upload($upload, $alt, $actor),
        ], 201, AdminController::HEADERS);
    }

    private function index(Request $request): Response
    {
        $before = $request->query->all()['before'] ?? '';
        if (!is_string($before) || ($before !== '' && !Uuid::isValid($before, Uuid::FORMAT_RFC_4122))) {
            return AdminController::error(400);
        }
        $rows = $this->library->list($before);
        $media = array_slice($rows, 0, 50);

        return new JsonResponse([
            'media' => $media,
            'before' => count($rows) > 50 ? $media[49]['id'] : null,
            'csrf' => $this->csrf->getToken(self::SCOPE)->getValue(),
        ], headers: AdminController::HEADERS);
    }

    private function image(string $id): Response
    {
        $file = $this->library->image($id);
        if ($file === null) {
            return AdminController::error(404);
        }

        return new BinaryFileResponse($file['path'], headers: AdminController::HEADERS + [
            'Content-Type' => $file['mime'],
            'X-Content-Type-Options' => 'nosniff',
            'Content-Security-Policy' => "default-src 'none'; sandbox",
        ], public: false);
    }
}
