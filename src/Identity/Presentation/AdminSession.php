<?php

declare(strict_types=1);

namespace Dusk\Identity\Presentation;

use Dusk\Identity\Infrastructure\OwnerAccount;
use Dusk\Identity\Infrastructure\SessionRegistry;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorageInterface;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;

final readonly class AdminSession
{
    public function __construct(
        private TokenStorageInterface $tokens,
        private AuthorizationCheckerInterface $authorization,
        private SessionRegistry $sessions,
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
        $id = $this->identifier();
        $now = time();
        if (
            !is_int($started) || !is_int($seen) || $started > $seen || $seen > $now
            || $now - $started >= SessionRegistry::ABSOLUTE_SECONDS || $now - $seen >= SessionRegistry::IDLE_SECONDS
            || $id === null || !$this->sessions->resume($owner->getUserIdentifier(), $id, $started, $now)
        ) {
            $this->tokens->setToken(null);
            $request->getSession()->invalidate();

            return null;
        }

        $token->setAttribute('seen', $now);

        return $owner->getUserIdentifier();
    }

    public function identifier(): ?string
    {
        $token = $this->tokens->getToken();
        $id = $token !== null && $token->hasAttribute('registry_id') ? $token->getAttribute('registry_id') : null;

        return is_string($id) && preg_match('/\A[0-9a-f]{32}\z/', $id) === 1 ? $id : null;
    }
}
