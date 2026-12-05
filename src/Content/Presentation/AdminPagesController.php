<?php

declare(strict_types=1);

namespace Dusk\Content\Presentation;

use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Dusk\Content\Domain\PageDraft;
use Dusk\Content\Infrastructure\Pages;
use Dusk\Identity\Presentation\AdminController;
use Dusk\Identity\Presentation\AdminSession;
use InvalidArgumentException;
use JsonException;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Security\Csrf\CsrfToken;
use Symfony\Component\Security\Csrf\CsrfTokenManagerInterface;
use Symfony\Component\Uid\Uuid;
use Throwable;

final readonly class AdminPagesController
{
    private const string SCOPE = 'page-publication';

    public function __construct(
        private AdminSession $session,
        private CsrfTokenManagerInterface $csrf,
        private Pages $pages,
    ) {
    }

    public function __invoke(Request $request, ?string $id = null): Response
    {
        try {
            $actor = $this->session->currentAccount($request);
            if ($actor === null) {
                return AdminController::error(403);
            }
            if ($request->getRealMethod() !== 'POST') {
                return $this->list($request);
            }

            $token = $request->headers->get('X-Dusk-CSRF', '');
            if (!$this->csrf->isTokenValid(new CsrfToken(self::SCOPE, $token ?? ''))) {
                return AdminController::error(403);
            }
            $this->csrf->removeToken(self::SCOPE);
            if ($request->getContentTypeFormat() !== 'json') {
                return AdminController::error(400);
            }
            $body = stream_get_contents($request->getContent(true), 65537);
            if ($body === false || strlen($body) > 65536) {
                return AdminController::error(400);
            }
            $input = json_decode($body, true, depth: 4, flags: JSON_THROW_ON_ERROR);
            if (!is_array($input)) {
                return AdminController::error(400);
            }

            return $id === null ? $this->create($input, $actor) : $this->publish($input, $id);
        } catch (JsonException | InvalidArgumentException) {
            return AdminController::error(400);
        } catch (UniqueConstraintViolationException) {
            return AdminController::error(409);
        } catch (Throwable) {
            return AdminController::error(503);
        }
    }

    private function list(Request $request): Response
    {
        $before = $request->query->all()['before'] ?? '';
        if (!is_string($before) || ($before !== '' && !Uuid::isValid($before, Uuid::FORMAT_RFC_4122))) {
            return AdminController::error(400);
        }
        $rows = $this->pages->list($before);
        $page = array_slice($rows, 0, 50);

        return new JsonResponse([
            'pages' => $page,
            'before' => count($rows) > 50 ? $page[49]['id'] : null,
            'csrf' => $this->csrf->getToken(self::SCOPE)->getValue(),
        ], headers: AdminController::HEADERS);
    }

    /** @param array<array-key, mixed> $input */
    private function create(array $input, string $actor): Response
    {
        $slug = $input['slug'] ?? null;
        $title = $input['title'] ?? null;
        $body = $input['body'] ?? null;
        if (count($input) !== 3 || !is_string($slug) || !is_string($title) || !is_string($body)) {
            return AdminController::error(400);
        }

        return new JsonResponse([
            'id' => $this->pages->create(new PageDraft($slug, $title, $body), $actor),
        ], 201, AdminController::HEADERS);
    }

    /** @param array<array-key, mixed> $input */
    private function publish(array $input, string $id): Response
    {
        $revision = $input['revision'] ?? null;
        if (
            !Uuid::isValid($id, Uuid::FORMAT_RFC_4122) || count($input) !== 1
            || !is_string($revision) || !Uuid::isValid($revision, Uuid::FORMAT_RFC_4122)
        ) {
            return AdminController::error(400);
        }

        return $this->pages->publish($id, $revision)
            ? new Response(null, 204, AdminController::HEADERS)
            : AdminController::error(404);
    }
}
