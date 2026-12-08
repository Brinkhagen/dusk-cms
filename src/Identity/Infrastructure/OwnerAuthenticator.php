<?php

declare(strict_types=1);

namespace Dusk\Identity\Infrastructure;

use Dusk\Identity\Presentation\AdminController;
use Dusk\Shared\Infrastructure\Database\DatabaseConfigFile;
use Dusk\Shared\Infrastructure\Http\PrivateRequestRateLimit;
use JsonException;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorageInterface;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Exception\AuthenticationException;
use Symfony\Component\Security\Csrf\CsrfToken;
use Symfony\Component\Security\Csrf\CsrfTokenManagerInterface;
use Symfony\Component\Security\Http\Authenticator\AbstractAuthenticator;
use Symfony\Component\Security\Http\Authenticator\Passport\Badge\UserBadge;
use Symfony\Component\Security\Http\Authenticator\Passport\Passport;
use Symfony\Component\Security\Http\Authenticator\Passport\SelfValidatingPassport;
use Throwable;

final class OwnerAuthenticator extends AbstractAuthenticator
{
    public function __construct(
        private readonly OwnerCredentials $owner,
        private readonly DatabaseConfigFile $database,
        private readonly CsrfTokenManagerInterface $csrf,
        private readonly TokenStorageInterface $tokens,
        private readonly string $rateDirectory,
        private readonly SessionRegistry $sessions,
    ) {
    }

    public function supports(Request $request): bool
    {
        return $request->attributes->get('_route') === 'admin_session' && $request->getRealMethod() === 'POST';
    }

    public function authenticate(Request $request): Passport
    {
        try {
            if (!new PrivateRequestRateLimit($this->rateDirectory, 'admin_login')->accepts($request)) {
                throw new AuthenticationException(code: 429);
            }
            $value = $request->headers->get('X-Dusk-CSRF', '');
            if (!is_string($value) || !$this->csrf->isTokenValid(new CsrfToken('login', $value))) {
                throw new AuthenticationException(code: 403);
            }
            $this->csrf->removeToken('login');
            if ($request->getContentTypeFormat() !== 'json') {
                throw new AuthenticationException(code: 400);
            }

            $body = stream_get_contents($request->getContent(true), 8193);
            if ($body === false || strlen($body) > 8192) {
                throw new AuthenticationException(code: 400);
            }

            $input = json_decode($body, true, depth: 8, flags: JSON_THROW_ON_ERROR);
            if (
                !is_array($input) || !is_string($input['email'] ?? null)
                || !is_string($input['password'] ?? null)
            ) {
                throw new AuthenticationException(code: 400);
            }

            $account = $this->owner->verify($this->database->resolve(), $input['email'], $input['password']);
        } catch (AuthenticationException $failure) {
            throw $failure;
        } catch (JsonException) {
            throw new AuthenticationException(code: 400);
        } catch (Throwable) {
            throw new AuthenticationException(code: 503);
        }

        if ($account === null) {
            throw new AuthenticationException(code: 401);
        }

        return new SelfValidatingPassport(new UserBadge(
            $account->getUserIdentifier(),
            static fn () => $account,
        ));
    }

    public function onAuthenticationSuccess(Request $request, TokenInterface $token, string $firewallName): Response
    {
        if (!$request->getSession()->invalidate()) {
            $this->tokens->setToken(null);

            return AdminController::error(503);
        }
        $now = time();
        try {
            $token->setAttribute('registry_id', $this->sessions->register($token->getUserIdentifier(), $now));
        } catch (Throwable) {
            $this->tokens->setToken(null);

            return AdminController::error(503);
        }
        $token->setAttribute('started', $now);
        $token->setAttribute('seen', $now);

        return new Response(null, 204, AdminController::HEADERS);
    }

    public function onAuthenticationFailure(Request $request, AuthenticationException $exception): Response
    {
        $code = $exception->getCode();

        return AdminController::error(in_array($code, [400, 403, 429, 503], true) ? $code : 401);
    }
}
