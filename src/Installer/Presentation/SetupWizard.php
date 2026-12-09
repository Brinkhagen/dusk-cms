<?php

declare(strict_types=1);

namespace Dusk\Installer\Presentation;

use Dusk\Installer\Infrastructure\BrowserSetupGrant;
use Dusk\Installer\Infrastructure\BrowserSetupRateLimit;
use Dusk\Installer\Infrastructure\BrowserSetupSession;
use Dusk\Installer\Infrastructure\HostingPreflight;
use Dusk\Installer\Infrastructure\OperatorSetup;
use Dusk\Installer\Infrastructure\SetupAuthorization;
use Dusk\Shared\Infrastructure\Database\DatabaseConfig;
use Dusk\Shared\Infrastructure\Database\DatabaseConfigFile;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Security\Csrf\CsrfTokenManager;
use Symfony\Component\Security\Csrf\TokenStorage\SessionTokenStorage;
use Throwable;
use Twig\Environment;

/** Internal installer presentation. The application router does not expose it. */
final readonly class SetupWizard
{
    private const array HEADERS = [
        'Cache-Control' => 'no-store, private',
        'Content-Security-Policy' => "default-src 'none'; style-src 'self'; form-action 'self';"
            . " frame-ancestors 'none'; base-uri 'none'",
        'Content-Type' => 'text/html; charset=UTF-8',
        'Referrer-Policy' => 'strict-origin',
        'X-Content-Type-Options' => 'nosniff',
        'X-Robots-Tag' => 'noindex',
    ];

    public function __construct(
        private string $site,
        private string $origin,
        private RequestStack $requests,
        private Environment $templates,
    ) {
    }

    public function __invoke(Request $request): Response
    {
        if (!$request->isSecure() || $request->getSchemeAndHttpHost() !== $this->origin) {
            return $this->result($request, 404);
        }

        $write = $request->getRealMethod() === 'POST';
        if (!$write && $request->getRealMethod() !== 'GET') {
            return $this->result($request, 405, ['Allow' => 'GET, POST']);
        }
        if ($write && $request->headers->all('origin') !== [$this->origin]) {
            return $this->result($request, 403);
        }
        if ($write && !$this->validForm($request)) {
            return $this->result($request, 400);
        }

        try {
            return $this->run($request, $write);
        } catch (Throwable) {
            return $this->result($request, 503);
        }
    }

    private function run(Request $request, bool $write): Response
    {
        $storage = $this->site . '/var/setup';
        $authorization = new SetupAuthorization($storage);
        if (!is_dir($storage)) {
            return $this->result($request, 404);
        }
        $enabled = $authorization->isEnabled();
        if (!$enabled && $authorization->pendingAttempt() === null) {
            return $this->result($request, 404);
        }

        if (new HostingPreflight($this->site)->failures($request, $storage) !== []) {
            return $this->result($request, 503);
        }

        $session = new BrowserSetupSession($this->site)->create($request);
        $request->setSession($session);
        $csrf = new CsrfTokenManager(null, new SessionTokenStorage($this->requests), 'dusk-setup/');
        $guard = new BrowserSetupGrant($authorization, $csrf, new BrowserSetupRateLimit($storage), $this->origin);

        try {
            $canInstall = $guard->canInstall($request);
            if (!$canInstall && !$enabled) {
                return $this->result($request, 404);
            }

            if (!$write) {
                $step = $canInstall ? BrowserSetupGrant::INSTALL : BrowserSetupGrant::ACTIVATE;

                return new Response($this->templates->render('wizard.html.twig', [
                    'install' => $canInstall,
                    'csrf' => $csrf->getToken($step)->getValue(),
                ] + self::preferences($request)), headers: self::HEADERS);
            }

            $token = $request->request->getString('csrf');
            if (!$canInstall) {
                if (!$guard->activate($request, $request->request->getString('token'), $token)) {
                    return $this->result($request, 403);
                }

                return new RedirectResponse(self::preferences($request)['setupPath'], 303, self::HEADERS);
            }

            $config = $this->databaseFromForm($request);
            if ($config === null) {
                return $this->result($request, 400);
            }
            $setup = new OperatorSetup($authorization, $this->site . '/migrations/versions.php');
            $setup->installFromBrowser(
                $request,
                $guard,
                new DatabaseConfigFile($this->site),
                $config,
                $token,
                $request->request->getString('email'),
                $request->request->getString('password'),
            );
            $session->invalidate();

            return new RedirectResponse('/admin/login', 303, self::HEADERS);
        } finally {
            if ($session->isStarted()) {
                $session->save();
            }
        }
    }

    private function validForm(Request $request): bool
    {
        $length = $request->headers->get('Content-Length', '');

        return $request->headers->get('Content-Type') === 'application/x-www-form-urlencoded'
            && is_string($length) && preg_match('/\A[0-9]{1,4}\z/', $length) === 1 && (int) $length <= 8192;
    }

    private function databaseFromForm(Request $request): ?DatabaseConfig
    {
        $port = $request->request->getString('port');
        if (preg_match('/\A[0-9]{1,5}\z/', $port) !== 1) {
            return null;
        }

        try {
            return new DatabaseConfig(
                $request->request->getString('host'),
                (int) $port,
                $request->request->getString('database'),
                $request->request->getString('username'),
                $request->request->getString('database_password'),
                $request->request->getString('prefix'),
            );
        } catch (\InvalidArgumentException) {
            return null;
        }
    }

    /** @return array{locale: string, mode: string, setupPath: string} */
    private static function preferences(Request $request): array
    {
        $query = $request->query->all();
        $locale = ($query['lang'] ?? null) === 'de' ? 'de' : 'en';
        $mode = $query['appearance'] ?? null;
        $mode = $mode === 'light' || $mode === 'dark' ? $mode : 'system';
        $parameters = [];
        if ($locale === 'de') {
            $parameters['lang'] = $locale;
        }
        if ($mode !== 'system') {
            $parameters['appearance'] = $mode;
        }

        return [
            'locale' => $locale,
            'mode' => $mode,
            'setupPath' => '/setup' . ($parameters === [] ? '' : '?' . http_build_query($parameters)),
        ];
    }

    /** @param array<string, string> $headers */
    private function result(Request $request, int $status, array $headers = []): Response
    {
        return new Response($this->templates->render('result.html.twig', [
            'retry' => $status === 400 || $status === 403,
        ] + self::preferences($request)), $status, self::HEADERS + $headers);
    }
}
