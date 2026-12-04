<?php

declare(strict_types=1);

namespace Dusk\Identity\Infrastructure;

use InvalidArgumentException;
use Symfony\Component\Security\Core\User\EquatableInterface;
use Symfony\Component\Security\Core\User\UserInterface;

final readonly class OwnerAccount implements UserInterface, EquatableInterface
{
    /** @var non-empty-string */
    private string $id;

    public function __construct(string $id, private string $credentialVersion)
    {
        if ($id === '') {
            throw new InvalidArgumentException('An owner identifier is required.');
        }

        $this->id = $id;
    }

    public function getUserIdentifier(): string
    {
        return $this->id;
    }

    /** @return list<string> */
    public function getRoles(): array
    {
        return ['ROLE_OWNER'];
    }

    public function isEqualTo(UserInterface $user): bool
    {
        return $user instanceof self && $user->id === $this->id && isset($this->credentialVersion)
            && hash_equals($this->credentialVersion, $user->credentialVersion);
    }

    public function eraseCredentials(): void
    {
    }
}
