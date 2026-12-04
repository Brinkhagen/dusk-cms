<?php

declare(strict_types=1);

namespace Dusk\Identity\Infrastructure;

use Dusk\Shared\Infrastructure\Database\DatabaseConfig;
use SensitiveParameter;
use Symfony\Component\HttpFoundation\Session\SessionInterface;

final readonly class AdminSession
{
    public const int IDLE_SECONDS = 1800;
    private const int ABSOLUTE_SECONDS = 28800;
    private const string KEY = 'dusk.admin.identity';

    public function __construct(private OwnerCredentials $owner)
    {
    }

    public function login(
        SessionInterface $session,
        #[SensitiveParameter] DatabaseConfig $config,
        #[SensitiveParameter] string $email,
        #[SensitiveParameter] string $password,
    ): bool {
        $id = $this->owner->verify($config, $email, $password);
        if ($id === null || !$session->invalidate()) {
            return false;
        }

        $now = time();
        $session->set(self::KEY, ['id' => $id, 'started' => $now, 'seen' => $now]);

        return true;
    }

    public function current(SessionInterface $session, #[SensitiveParameter] DatabaseConfig $config): ?string
    {
        $state = $session->get(self::KEY);
        if ($state === null) {
            return null;
        }

        $now = time();
        if (
            !is_array($state) || !is_string($state['id'] ?? null)
            || !is_int($state['started'] ?? null) || !is_int($state['seen'] ?? null)
            || $state['started'] > $state['seen'] || $state['seen'] > $now
            || $now - $state['started'] >= self::ABSOLUTE_SECONDS || $now - $state['seen'] >= self::IDLE_SECONDS
            || !$this->owner->isCurrent($config, $state['id'])
        ) {
            $session->invalidate();

            return null;
        }

        $state['seen'] = $now;
        $session->set(self::KEY, $state);

        return $state['id'];
    }
}
