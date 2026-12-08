<?php

declare(strict_types=1);

namespace Dusk\Content\Presentation;

use Dusk\Maintenance\Domain\PerformanceOptions;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

final class PublicResponsePerformance
{
    public function eligible(Request $request): bool
    {
        return $request->isMethodCacheable() && $request->query->count() === 0
            && $request->cookies->count() === 0 && !$request->headers->has('Authorization')
            && $request->getUser() === null && !$request->hasSession(skipIfUninitialized: true);
    }

    public function finalize(
        Request $request,
        Response $response,
        int|float $started,
        PerformanceOptions $options,
        bool $eligible,
    ): Response {
        if ($options->timing && $eligible && $response->getStatusCode() === 200) {
            $milliseconds = (hrtime(true) - $started) / 1_000_000;
            $response->headers->set('Server-Timing', sprintf('dusk;dur=%.2F', $milliseconds));
        } else {
            $response->headers->remove('X-Dusk-Render-Cache');
        }
        if (
            !$options->revalidation || !$eligible || $response->getStatusCode() !== 200
            || $response->headers->getCookies() !== []
        ) {
            return $response;
        }

        $content = $response->getContent();
        if (is_string($content)) {
            // Derive the validator from the newly rendered public representation on each request.
            $response->headers->set('Cache-Control', 'private, max-age=0, must-revalidate');
            $response->setEtag(hash('sha256', $content), weak: true);
            $response->isNotModified($request);
        }

        return $response;
    }
}
