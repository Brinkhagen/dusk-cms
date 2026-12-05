<?php

declare(strict_types=1);

namespace Dusk\Identity\Presentation;

use Dusk\Identity\Infrastructure\OwnerAccount;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorageInterface;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;

final readonly class AdminSession
{
    public const int IDLE_SECONDS = 1800;
    private const int ABSOLUTE_SECONDS = 28800;

    public function __construct(
        private TokenStorageInterface $tokens,
        private AuthorizationCheckerInterface $authorization,
    ) {
    }

    public function currentAccount(Request $request): ?string
    {
        $token = $this->tokens->getToken();
        $owner = $token?->getUser();
        if ($token === null || !$owner instanceof OwnerAccount || !$this->authorization->isGranted('ROLE_DUSK_ADMIN')) {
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
}
