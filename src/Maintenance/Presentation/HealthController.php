<?php

declare(strict_types=1);

namespace Dusk\Maintenance\Presentation;

use Symfony\Component\HttpFoundation\JsonResponse;

final class HealthController
{
    public function __invoke(): JsonResponse
    {
        return new JsonResponse(['status' => 'ok'], headers: ['Cache-Control' => 'no-store, private']);
    }
}
