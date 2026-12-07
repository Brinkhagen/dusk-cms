<?php

declare(strict_types=1);

namespace Dusk\Theme\Presentation;

use Dusk\Identity\Presentation\AdminController;
use Dusk\Identity\Presentation\AdminSession;
use Dusk\Theme\Infrastructure\Navigation;
use InvalidArgumentException;
use JsonException;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Security\Csrf\CsrfToken;
use Symfony\Component\Security\Csrf\CsrfTokenManagerInterface;
use Symfony\Component\Uid\Uuid;
use Throwable;

final readonly class AdminNavigationController
{
    private const string SCOPE = 'site-navigation';

    public function __construct(
        private AdminSession $session,
        private CsrfTokenManagerInterface $csrf,
        private Navigation $navigation,
    ) {
    }

    public function __invoke(Request $request): Response
    {
        try {
            if ($this->session->currentAccount($request) === null) {
                return AdminController::error(403);
            }

            return $request->getRealMethod() === 'POST' ? $this->save($request) : $this->edit($request);
        } catch (JsonException | InvalidArgumentException) {
            return AdminController::error(400);
        } catch (Throwable) {
            return AdminController::error(503);
        }
    }

    private function edit(Request $request): Response
    {
        $before = $request->query->all()['before'] ?? '';
        if (!is_string($before) || ($before !== '' && !Uuid::isValid($before, Uuid::FORMAT_RFC_4122))) {
            return AdminController::error(400);
        }
        $current = $this->navigation->current();
        $choices = $this->navigation->published(before: $before);
        $page = array_slice($choices, 0, 50);

        return new JsonResponse([
            'revision' => $current['revision'],
            'selected' => $current['ids'],
            'resolved' => $this->navigation->published($current['ids']),
            'choices' => $page,
            'before' => count($choices) > 50 ? $page[49]['id'] : null,
            'csrf' => $this->csrf->getToken(self::SCOPE)->getValue(),
        ], headers: AdminController::HEADERS);
    }

    private function save(Request $request): Response
    {
        $token = $request->headers->get('X-Dusk-CSRF', '');
        if (!$this->csrf->isTokenValid(new CsrfToken(self::SCOPE, $token ?? ''))) {
            return AdminController::error(403);
        }
        $this->csrf->removeToken(self::SCOPE);
        if ($request->getContentTypeFormat() !== 'json') {
            return AdminController::error(400);
        }
        $body = stream_get_contents($request->getContent(true), 8193);
        if ($body === false || strlen($body) > 8192) {
            return AdminController::error(400);
        }
        $input = json_decode($body, true, depth: 4, flags: JSON_THROW_ON_ERROR);
        if (
            !is_array($input) || count($input) !== 2 || !is_int($input['revision'] ?? null)
            || $input['revision'] < 0 || !is_array($input['items'] ?? null)
        ) {
            return AdminController::error(400);
        }

        return $this->navigation->save($input['revision'], $input['items'])
            ? new Response(null, 204, AdminController::HEADERS)
            : AdminController::error(409);
    }
}
