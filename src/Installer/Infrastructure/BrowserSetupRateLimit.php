<?php

declare(strict_types=1);

namespace Dusk\Installer\Infrastructure;

use Dusk\Shared\Infrastructure\Http\PrivateRequestRateLimit;
use Symfony\Component\HttpFoundation\Request;

final readonly class BrowserSetupRateLimit
{
    private PrivateRequestRateLimit $limit;

    public function __construct(string $directory)
    {
        $this->limit = new PrivateRequestRateLimit($directory, 'setup_limits');
    }

    public function accepts(Request $request): bool
    {
        return $this->limit->accepts($request);
    }
}
