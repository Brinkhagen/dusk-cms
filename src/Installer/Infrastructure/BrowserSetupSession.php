<?php

declare(strict_types=1);

namespace Dusk\Installer\Infrastructure;

use Dusk\Shared\Infrastructure\Http\PrivateHttpsSession;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Session\Session;

final readonly class BrowserSetupSession
{
    public function __construct(private string $projectDirectory)
    {
    }

    public function create(Request $request): Session
    {
        return new PrivateHttpsSession(
            $this->projectDirectory . '/var/setup/sessions',
            '__Host-DuskSetup',
            300,
        )->create($request);
    }
}
