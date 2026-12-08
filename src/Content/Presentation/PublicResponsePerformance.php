<?php

declare(strict_types=1);

namespace Dusk\Content\Presentation;

use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

final class PublicResponsePerformance
{
    public function finalize(Request $request, Response $response, int|float $started): Response
    {
        if (getenv('DUSK_MEASURE_PUBLIC_REQUESTS', true) === '1') {
            $milliseconds = (hrtime(true) - $started) / 1_000_000;
            $response->headers->set('Server-Timing', sprintf('dusk;dur=%.2F', $milliseconds));
        }
        if (
            getenv('DUSK_PUBLIC_REVALIDATION', true) !== '1' || $response->getStatusCode() !== 200
            || !$request->isMethodCacheable() || $request->query->count() !== 0
            || $request->cookies->count() !== 0 || $request->headers->has('Authorization')
            || $request->getUser() !== null || $request->hasSession(skipIfUninitialized: true)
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
