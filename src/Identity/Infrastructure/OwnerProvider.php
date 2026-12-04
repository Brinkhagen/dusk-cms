<?php

declare(strict_types=1);

namespace Dusk\Identity\Infrastructure;

use Dusk\Shared\Infrastructure\Database\DatabaseConfigFile;
use Symfony\Component\Security\Core\Exception\UserNotFoundException;
use Symfony\Component\Security\Core\User\UserInterface;
use Symfony\Component\Security\Core\User\UserProviderInterface;

/** @implements UserProviderInterface<OwnerAccount> */
final readonly class OwnerProvider implements UserProviderInterface
{
    public function __construct(private OwnerCredentials $owner, private DatabaseConfigFile $database)
    {
    }

    public function loadUserByIdentifier(string $identifier): OwnerAccount
    {
        if (!$this->owner->isCurrent($this->database->resolve(), $identifier)) {
            throw new UserNotFoundException();
        }

        return new OwnerAccount($identifier);
    }

    public function refreshUser(UserInterface $user): OwnerAccount
    {
        return $this->loadUserByIdentifier($user->getUserIdentifier());
    }

    public function supportsClass(string $class): bool
    {
        return $class === OwnerAccount::class;
    }
}
