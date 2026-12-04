<?php

declare(strict_types=1);

namespace Dusk\Identity\Presentation;

use Dusk\Identity\Infrastructure\OwnerAccount;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorageInterface;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;
use Symfony\Component\Security\Csrf\CsrfToken;
use Symfony\Component\Security\Csrf\CsrfTokenManagerInterface;
use Throwable;

final readonly class AdminController
{
    public const array HEADERS = ['Cache-Control' => 'no-store, private', 'X-Robots-Tag' => 'noindex'];
    public const int IDLE_SECONDS = 1800;
    private const int ABSOLUTE_SECONDS = 28800;

    public function __construct(
        private string $project,
        private TokenStorageInterface $tokens,
        private AuthorizationCheckerInterface $authorization,
        private CsrfTokenManagerInterface $csrf,
    ) {
    }

    public function __invoke(Request $request): Response
    {
        try {
            return $this->handle($request);
        } catch (Throwable) {
            return self::error(503);
        }
    }

    private function handle(Request $request): Response
    {
        $id = $this->currentOwner($request);
        $route = $request->attributes->get('_route');
        if ($route === 'admin_logout') {
            $value = $request->headers->get('X-Dusk-CSRF', '');
            if ($id === null || !is_string($value) || !$this->csrf->isTokenValid(new CsrfToken('logout', $value))) {
                return self::error(403);
            }
            $this->tokens->setToken(null);

            return $request->getSession()->invalidate()
                ? new Response(null, 204, self::HEADERS)
                : self::error(503);
        }
        if ($route === 'admin_shell') {
            return $id === null ? new RedirectResponse('/admin/login', 303, self::HEADERS) : $this->shell();
        }
        if ($route === 'admin_login') {
            return $id === null ? $this->shell() : new RedirectResponse('/admin', 303, self::HEADERS);
        }
        if ($request->getRealMethod() !== 'GET' && $request->getRealMethod() !== 'HEAD') {
            return self::error(403);
        }

        return new JsonResponse([
            'identity' => $id === null ? null : ['id' => $id, 'role' => 'owner'],
            'csrf' => $this->csrf->getToken($id === null ? 'login' : 'logout')->getValue(),
        ], headers: self::HEADERS);
    }

    private function currentOwner(Request $request): ?string
    {
        $token = $this->tokens->getToken();
        $owner = $token?->getUser();
        if ($token === null || !$owner instanceof OwnerAccount || !$this->authorization->isGranted('ROLE_OWNER')) {
            return null;
        }

        $started = $token->hasAttribute('started') ? $token->getAttribute('started') : null;
        $seen = $token->hasAttribute('seen') ? $token->getAttribute('seen') : null;
        $now = time();
        if (
            !is_int($started) || !is_int($seen) || $started > $seen || $seen > $now
            || $now - $started >= self::ABSOLUTE_SECONDS || $now - $seen >= self::IDLE_SECONDS
        ) {
            $this->tokens->setToken(null);
            $request->getSession()->invalidate();

            return null;
        }

        $token->setAttribute('seen', $now);

        return $owner->getUserIdentifier();
    }

    private function shell(): Response
    {
        $path = $this->project . '/public/build/admin/index.html';
        $html = is_file($path) ? file_get_contents($path) : false;

        return $html === false ? self::error(503) : new Response(
            str_replace('./assets/', '/build/admin/assets/', $html),
            headers: self::HEADERS + [
                'Content-Type' => 'text/html; charset=UTF-8',
                'Content-Security-Policy' => "default-src 'none'; script-src 'self'; style-src 'self';"
                    . " img-src 'self'; connect-src 'self';"
                    . " frame-ancestors 'none'; base-uri 'none'; form-action 'self'",
            ],
        );
    }

    public static function error(int $status): JsonResponse
    {
        return new JsonResponse(
            ['error' => Response::$statusTexts[$status] ?? 'Request failed'],
            $status,
            self::HEADERS,
        );
    }
}
