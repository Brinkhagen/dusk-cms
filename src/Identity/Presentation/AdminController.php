<?php

declare(strict_types=1);

namespace Dusk\Identity\Presentation;

use Dusk\Identity\Infrastructure\AdminSession;
use Dusk\Identity\Infrastructure\OwnerCredentials;
use Dusk\Installer\Infrastructure\SetupAuthorization;
use Dusk\Shared\Infrastructure\Database\DatabaseConfigFile;
use Dusk\Shared\Infrastructure\Http\PrivateHttpsSession;
use Dusk\Shared\Infrastructure\Http\PrivateRequestRateLimit;
use JsonException;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Security\Csrf\CsrfToken;
use Symfony\Component\Security\Csrf\CsrfTokenManager;
use Symfony\Component\Security\Csrf\TokenStorage\SessionTokenStorage;
use Throwable;

final readonly class AdminController
{
    private const array HEADERS = ['Cache-Control' => 'no-store, private', 'X-Robots-Tag' => 'noindex'];

    public function __construct(
        private string $project,
        private RequestStack $requests,
        private DatabaseConfigFile $database,
    ) {
    }

    public function __invoke(Request $request): Response
    {
        $origin = getenv('DUSK_ADMIN_ORIGIN', true);
        if (!$request->isSecure() || $origin !== $request->getSchemeAndHttpHost()) {
            return $this->error(404);
        }

        $write = $request->getRealMethod() === 'POST';
        if ($write && $request->headers->all('origin') !== [$origin]) {
            return $this->error(403);
        }

        try {
            return $this->handle($request, $write);
        } catch (Throwable) {
            return $this->error(503);
        }
    }

    private function handle(Request $request, bool $write): Response
    {
        $setup = new SetupAuthorization($this->project . '/var/setup');
        if ($setup->installedAttempt() === null) {
            return $this->error(404);
        }

        $config = $this->database->resolve();
        $session = new PrivateHttpsSession(
            $this->project . '/var/identity/sessions',
            '__Host-DuskAdmin',
            AdminSession::IDLE_SECONDS,
        )->create($request);
        $request->setSession($session);
        $identity = new AdminSession(new OwnerCredentials($setup));
        $csrf = new CsrfTokenManager(null, new SessionTokenStorage($this->requests), 'dusk-admin/');
        $route = $request->attributes->get('_route');

        try {
            if ($write) {
                if ($route === 'admin_logout') {
                    if (!$this->consumeCsrf($request, $csrf, 'logout')) {
                        return $this->error(403);
                    }

                    return $session->invalidate() ? new Response(null, 204, self::HEADERS) : $this->error(503);
                }

                $limit = new PrivateRequestRateLimit($this->project . '/var/identity/rate-limits', 'admin_login');
                if (!$limit->accepts($request)) {
                    return $this->error(429);
                }
                if (!$this->consumeCsrf($request, $csrf, 'login')) {
                    return $this->error(403);
                }
                if ($request->getContentTypeFormat() !== 'json') {
                    return $this->error(400);
                }

                $body = stream_get_contents($request->getContent(true), 8193);
                if ($body === false || strlen($body) > 8192) {
                    return $this->error(400);
                }

                try {
                    $input = json_decode($body, true, depth: 8, flags: JSON_THROW_ON_ERROR);
                } catch (JsonException) {
                    return $this->error(400);
                }
                if (
                    !is_array($input) || !is_string($input['email'] ?? null)
                    || !is_string($input['password'] ?? null)
                ) {
                    return $this->error(400);
                }

                return $identity->login($session, $config, $input['email'], $input['password'])
                    ? new Response(null, 204, self::HEADERS)
                    : $this->error(401);
            }

            $id = $identity->current($session, $config);
            if ($route === 'admin_shell') {
                return $id === null ? new RedirectResponse('/admin/login', 303, self::HEADERS) : $this->shell();
            }
            if ($route === 'admin_login') {
                return $id === null ? $this->shell() : new RedirectResponse('/admin', 303, self::HEADERS);
            }

            return new JsonResponse([
                'identity' => $id === null ? null : ['id' => $id, 'role' => 'owner'],
                'csrf' => $csrf->getToken($id === null ? 'login' : 'logout')->getValue(),
            ], headers: self::HEADERS);
        } finally {
            if ($session->isStarted()) {
                $session->save();
            }
        }
    }

    private function consumeCsrf(Request $request, CsrfTokenManager $manager, string $step): bool
    {
        $value = $request->headers->get('X-Dusk-CSRF', '');
        if (!is_string($value) || !$manager->isTokenValid(new CsrfToken($step, $value))) {
            return false;
        }
        $manager->removeToken($step);

        return true;
    }

    private function shell(): Response
    {
        $path = $this->project . '/public/build/admin/index.html';
        $html = is_file($path) ? file_get_contents($path) : false;

        return $html === false ? $this->error(503) : new Response(
            str_replace('./assets/', '/build/admin/assets/', $html),
            headers: self::HEADERS + [
                'Content-Type' => 'text/html; charset=UTF-8',
                'Content-Security-Policy' => "default-src 'none'; script-src 'self'; style-src 'self';"
                    . " img-src 'self'; connect-src 'self';"
                    . " frame-ancestors 'none'; base-uri 'none'; form-action 'self'",
            ],
        );
    }

    private function error(int $status): JsonResponse
    {
        return new JsonResponse(
            ['error' => Response::$statusTexts[$status] ?? 'Request failed'],
            $status,
            self::HEADERS,
        );
    }
}
