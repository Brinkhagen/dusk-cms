<?php

declare(strict_types=1);

namespace Dusk\Theme\Presentation;

use Dusk\Content\Infrastructure\Pages;
use Dusk\Identity\Presentation\AdminController;
use Dusk\Identity\Presentation\AdminSession;
use Dusk\Installer\Infrastructure\SetupAuthorization;
use Dusk\Theme\Domain\StandardTheme;
use Dusk\Theme\Domain\ThemeView;
use Dusk\Theme\Infrastructure\SiteIdentity;
use Dusk\Theme\Infrastructure\StandardThemeSettings;
use InvalidArgumentException;
use JsonException;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;
use Symfony\Component\Security\Csrf\CsrfToken;
use Symfony\Component\Security\Csrf\CsrfTokenManagerInterface;
use Throwable;

final readonly class AdminStandardThemesController
{
    private const string SCOPE = 'standard-themes';

    public function __construct(
        private AdminSession $session,
        private AuthorizationCheckerInterface $authorization,
        private CsrfTokenManagerInterface $csrf,
        private StandardThemeSettings $themes,
        private SiteIdentity $identity,
        private DefaultTheme $renderer,
        private Pages $pages,
        private SetupAuthorization $setup,
    ) {
    }

    public function __invoke(Request $request, ?string $theme = null): Response
    {
        try {
            if ($this->session->currentAccount($request) === null || !$this->authorization->isGranted('ROLE_OWNER')) {
                return AdminController::error(403);
            }
            $flagshipDemo = in_array(getenv('DUSK_DEMO_PROFILE', true), ['dusk', 'empty'], true);
            $state = $this->themes->current();
            $available = StandardTheme::cases();
            if ($flagshipDemo) {
                $available = [StandardTheme::Default];
            } elseif ($this->setup->hasFlagshipThemePolicy()) {
                // A restored site can still manage its selected and previously configured profiles.
                $available = array_values(array_filter($available, static fn (StandardTheme $profile): bool =>
                    $profile === StandardTheme::Default || $state['active'] === $profile
                    || isset($state['settings'][$profile->value])));
            }
            if ($theme !== null) {
                $profile = StandardTheme::tryFrom($theme);
                if ($profile === null || !in_array($profile, $available, true)) {
                    return AdminController::error(404);
                }
                $request->getSession()->save();
                $response = $this->renderer->render(ThemeView::Home, [
                    'posts' => array_slice($this->pages->publishedPosts('', '', ''), 0, 10),
                ], '/', $profile);
                $response->headers->add(AdminController::HEADERS);
                $response->headers->set('X-Robots-Tag', 'noindex, nofollow');

                return $response;
            }
            if ($request->getRealMethod() !== 'POST') {
                $identity = $this->identity->appearance();
                if (!isset($state['settings'][StandardTheme::Default->value])) {
                    $state['settings'][StandardTheme::Default->value] = [
                        'mode' => $identity->mode, 'palette' => $identity->palette, 'layout' => $identity->layout,
                    ];
                }

                return new JsonResponse($state + [
                    'available' => array_column($available, 'value'),
                    'csrf' => $this->csrf->getToken(self::SCOPE)->getValue(),
                ], headers: AdminController::HEADERS);
            }

            return $this->change($request, $available);
        } catch (InvalidArgumentException | JsonException) {
            return AdminController::error(400);
        } catch (Throwable) {
            return AdminController::error(503);
        }
    }

    /** @param list<StandardTheme> $available */
    private function change(Request $request, array $available): Response
    {
        $token = $request->headers->get('X-Dusk-CSRF', '') ?? '';
        if (!$this->csrf->isTokenValid(new CsrfToken(self::SCOPE, $token))) {
            return AdminController::error(403);
        }
        $this->csrf->removeToken(self::SCOPE);
        $body = stream_get_contents($request->getContent(true), 2049);
        if ($request->getContentTypeFormat() !== 'json' || $body === false || strlen($body) > 2048) {
            return AdminController::error(400);
        }
        $data = json_decode($body, true, depth: 4, flags: JSON_THROW_ON_ERROR);
        if (
            !is_array($data) || count($data) !== 4 || !array_key_exists('options', $data)
            || !is_int($revision = $data['revision'] ?? null) || $revision < 0
            || !is_string($id = $data['theme'] ?? null) || ($theme = StandardTheme::tryFrom($id)) === null
            || !is_string($action = $data['action'] ?? null)
        ) {
            return AdminController::error(400);
        }

        if (!in_array($theme, $available, true)) {
            return AdminController::error(404);
        }
        if (
            $theme !== StandardTheme::Default && is_array($data['options'])
            && in_array($data['options']['layout'] ?? null, ['product', 'showcase'], true)
        ) {
            return AdminController::error(400);
        }

        return $this->themes->change($revision, $theme, $action, $data['options'])
            ? new Response(null, 204, AdminController::HEADERS)
            : AdminController::error(409);
    }
}
