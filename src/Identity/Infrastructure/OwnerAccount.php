<?php

declare(strict_types=1);

namespace Dusk\Identity\Infrastructure;

use InvalidArgumentException;
use Symfony\Component\Security\Core\User\UserInterface;

final readonly class OwnerAccount implements UserInterface
{
    /** @var non-empty-string */
    private string $id;

    public function __construct(string $id)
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

    public function eraseCredentials(): void
    {
    }
}
