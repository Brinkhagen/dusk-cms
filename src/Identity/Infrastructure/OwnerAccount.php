<?php

declare(strict_types=1);

namespace Dusk\Identity\Infrastructure;

use InvalidArgumentException;
use Symfony\Component\Security\Core\User\EquatableInterface;
use Symfony\Component\Security\Core\User\UserInterface;

final class OwnerAccount implements UserInterface, EquatableInterface
{
    /** @var non-empty-string */
    private readonly string $id;

    // Older serialized sessions have no version and must authenticate again.
    private ?string $credentialVersion = null;

    public function __construct(string $id, string $credentialVersion)
    {
        if ($id === '') {
            throw new InvalidArgumentException('An owner identifier is required.');
        }

        $this->id = $id;
        $this->credentialVersion = $credentialVersion;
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
        return $user instanceof self && $user->id === $this->id
            && $this->credentialVersion !== null && $user->credentialVersion !== null
            && hash_equals($this->credentialVersion, $user->credentialVersion);
    }

    public function eraseCredentials(): void
    {
    }
}
