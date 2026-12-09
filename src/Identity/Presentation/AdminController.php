<?php

declare(strict_types=1);

namespace Dusk\Identity\Presentation;

use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Dusk\Content\Infrastructure\Pages;
use Dusk\Identity\Infrastructure\AccountManagement;
use Dusk\Identity\Infrastructure\SessionRegistry;
use Dusk\Shared\Infrastructure\Http\PrivateRequestRateLimit;
use InvalidArgumentException;
use JsonException;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorageInterface;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;
use Symfony\Component\Security\Csrf\CsrfToken;
use Symfony\Component\Security\Csrf\CsrfTokenManagerInterface;
use Symfony\Component\Uid\Uuid;
use Throwable;

final readonly class AdminController
{
    public const array HEADERS = ['Cache-Control' => 'no-store, private', 'X-Robots-Tag' => 'noindex'];

    public function __construct(
        private string $project,
        private TokenStorageInterface $tokens,
        private AuthorizationCheckerInterface $authorization,
        private CsrfTokenManagerInterface $csrf,
        private AccountManagement $accounts,
        private AdminSession $session,
        private SessionRegistry $sessions,
        private Pages $pages,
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
        $id = $this->session->currentAccount($request);
        $route = $request->attributes->get('_route');
        if ($route === 'admin_overview') {
            return $id === null ? self::error(403)
                : new JsonResponse($this->pages->publishedCounts(), headers: self::HEADERS);
        }
        if ($route === 'admin_active_sessions') {
            return $id === null ? self::error(403) : $this->manageSessions($request, $id);
        }
        if ($route === 'admin_password') {
            return $id === null ? self::error(403) : $this->password($request, $id);
        }
        if ($route === 'admin_accounts') {
            return $id === null || !$this->authorization->isGranted('ROLE_OWNER')
                ? self::error(403)
                : $this->manageAccounts($request, $id);
        }
        if ($route === 'admin_logout') {
            $value = $request->headers->get('X-Dusk-CSRF', '');
            $session = $this->session->identifier();
            if (
                $id === null || $session === null || !is_string($value)
                || !$this->csrf->isTokenValid(new CsrfToken('logout', $value))
            ) {
                return self::error(403);
            }
            $this->sessions->revoke($id, $session, audit: false);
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
            'identity' => $id === null ? null : [
                'id' => $id,
                'role' => $this->authorization->isGranted('ROLE_OWNER') ? 'owner' : 'administrator',
            ],
            'csrf' => $this->csrf->getToken($id === null ? 'login' : 'logout')->getValue(),
        ], headers: self::HEADERS);
    }

    private function manageSessions(Request $request, string $account): Response
    {
        $current = $this->session->identifier();
        if ($request->getRealMethod() !== 'POST') {
            return new JsonResponse([
                'sessions' => $this->sessions->active($account, time()),
                'current' => $current,
                'csrf' => $this->csrf->getToken('session-revocation')->getValue(),
            ], headers: self::HEADERS);
        }
        if (!$this->useMutationToken($request, 'session-revocation')) {
            return self::error(403);
        }
        try {
            $input = $this->readMutation($request);
            if (
                !is_array($input) || array_keys($input) !== ['id'] || !is_string($id = $input['id'])
                || preg_match('/\A[0-9a-f]{32}\z/', $id) !== 1 || $id === $current
            ) {
                return self::error(400);
            }

            return $this->sessions->revoke($account, $id, audit: true)
                ? new Response(null, 204, self::HEADERS)
                : self::error(404);
        } catch (JsonException) {
            return self::error(400);
        }
    }

    private function manageAccounts(Request $request, string $actor): Response
    {
        if ($request->getRealMethod() === 'GET' || $request->getRealMethod() === 'HEAD') {
            $after = $request->query->get('after', '');
            if ($after !== '' && !Uuid::isValid($after, Uuid::FORMAT_RFC_4122)) {
                return self::error(400);
            }
            $rows = $this->accounts->list($after);
            $page = array_slice($rows, 0, 50);

            return new JsonResponse([
                'accounts' => $page,
                'next' => count($rows) > 50 ? $page[49]['id'] : null,
                'csrf' => $this->csrf->getToken('accounts')->getValue(),
            ], headers: self::HEADERS);
        }

        if (!$this->useMutationToken($request, 'accounts')) {
            return self::error(403);
        }
        try {
            $input = $this->readMutation($request);
            if (!is_array($input)) {
                return self::error(400);
            }
            if (
                array_keys($input) === ['id'] && is_string($input['id'])
                && Uuid::isValid($input['id'], Uuid::FORMAT_RFC_4122)
            ) {
                return $this->accounts->disable($actor, $input['id'])
                    ? new Response(null, 204, self::HEADERS)
                    : self::error(404);
            }
            if (count($input) !== 2 || !is_string($input['email'] ?? null) || !is_string($input['password'] ?? null)) {
                return self::error(400);
            }

            return new JsonResponse([
                'id' => $this->accounts->create($actor, $input['email'], $input['password']),
            ], 201, self::HEADERS);
        } catch (JsonException | InvalidArgumentException) {
            return self::error(400);
        } catch (UniqueConstraintViolationException) {
            return self::error(409);
        }
    }

    private function password(Request $request, string $id): Response
    {
        if ($request->getRealMethod() !== 'POST') {
            return new JsonResponse(['csrf' => $this->csrf->getToken('password')->getValue()], headers: self::HEADERS);
        }
        if (!$this->useMutationToken($request, 'password')) {
            return self::error(403);
        }
        $limiter = new PrivateRequestRateLimit($this->project . '/var/identity/rate-limits', 'password');
        if (!$limiter->accepts($request)) {
            return self::error(429);
        }
        try {
            $input = $this->readMutation($request);
            if (
                !is_array($input) || count($input) !== 2
                || !is_string($input['current_password'] ?? null) || !is_string($input['password'] ?? null)
            ) {
                return self::error(400);
            }
            if (!$this->accounts->changePassword($id, $input['current_password'], $input['password'])) {
                return self::error(403);
            }
        } catch (JsonException | InvalidArgumentException) {
            return self::error(400);
        }

        $this->tokens->setToken(null);

        return $request->getSession()->invalidate()
            ? new Response(null, 204, self::HEADERS)
            : self::error(503);
    }

    private function useMutationToken(Request $request, string $scope): bool
    {
        $token = $request->headers->get('X-Dusk-CSRF', '');
        if (!is_string($token) || !$this->csrf->isTokenValid(new CsrfToken($scope, $token))) {
            return false;
        }
        $this->csrf->removeToken($scope);

        return true;
    }

    private function readMutation(Request $request): mixed
    {
        if ($request->getContentTypeFormat() !== 'json') {
            return null;
        }
        $body = stream_get_contents($request->getContent(true), 8193);

        return $body === false || strlen($body) > 8192
            ? null
            : json_decode($body, true, depth: 4, flags: JSON_THROW_ON_ERROR);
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
                    . " img-src 'self'; connect-src 'self'; frame-src 'self';"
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
