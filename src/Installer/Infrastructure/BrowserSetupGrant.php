<?php

declare(strict_types=1);

namespace Dusk\Installer\Infrastructure;

use InvalidArgumentException;
use SensitiveParameter;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Security\Csrf\CsrfToken;
use Symfony\Component\Security\Csrf\CsrfTokenManagerInterface;

final readonly class BrowserSetupGrant
{
    public const string ACTIVATE = 'dusk-setup-activate';
    public const string INSTALL = 'dusk-setup-install';

    private const string SESSION_KEY = 'dusk.setup.grant';
    private const int LIFETIME_SECONDS = 300;

    public function __construct(
        private SetupAuthorization $authorization,
        private CsrfTokenManagerInterface $csrf,
        private BrowserSetupRateLimit $rateLimit,
        private string $origin,
    ) {
        $parts = parse_url($origin);
        if (
            !is_array($parts) || ($parts['scheme'] ?? null) !== 'https'
            || filter_var($origin, FILTER_VALIDATE_URL) === false
            || array_diff(array_keys($parts), ['scheme', 'host', 'port']) !== []
        ) {
            throw new InvalidArgumentException('A canonical HTTPS setup origin is required.');
        }
    }

    /** Check the host before activation and contact the database only after an authorized grant. */
    public function activate(
        Request $request,
        #[SensitiveParameter]
        string $token,
        #[SensitiveParameter]
        string $csrfToken,
    ): bool {
        if (!$this->accepts($request, self::ACTIVATE, $csrfToken)) {
            return false;
        }

        $attempt = $this->authorization->claim($token);
        if ($attempt === null) {
            return false;
        }

        $session = $request->getSession();
        if (!$session->migrate(true)) {
            return false;
        }

        $session->set(self::SESSION_KEY, ['attempt' => $attempt, 'expires' => time() + self::LIFETIME_SECONDS]);

        return true;
    }

    public function canInstall(Request $request): bool
    {
        return $request->isSecure() && $request->getSchemeAndHttpHost() === $this->origin
            && $request->hasSession()
            && $this->matchingAttempt($request->getSession()->get(self::SESSION_KEY)) !== null;
    }

    public function takeMutation(Request $request, #[SensitiveParameter] string $csrfToken): ?string
    {
        if (!$this->accepts($request, self::INSTALL, $csrfToken)) {
            return null;
        }

        return $this->matchingAttempt($request->getSession()->remove(self::SESSION_KEY));
    }

    private function matchingAttempt(mixed $grant): ?string
    {
        $attempt = $this->authorization->pendingAttempt();
        if (
            !is_array($grant) || !is_int($grant['expires'] ?? null) || $grant['expires'] < time()
            || $attempt === null || ($grant['attempt'] ?? null) !== $attempt
        ) {
            return null;
        }

        return $attempt;
    }

    private function accepts(Request $request, string $step, #[SensitiveParameter] string $token): bool
    {
        if (
            !$request->hasSession() || $request->getRealMethod() !== 'POST' || !$request->isSecure()
            || $request->getSchemeAndHttpHost() !== $this->origin
            || $request->headers->all('origin') !== [$this->origin]
            || !$this->rateLimit->accepts($request)
            || !$this->csrf->isTokenValid(new CsrfToken($step, $token))
        ) {
            return false;
        }

        $this->csrf->removeToken($step);

        return true;
    }
}
