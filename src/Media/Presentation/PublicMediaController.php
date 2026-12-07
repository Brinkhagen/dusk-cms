<?php

declare(strict_types=1);

namespace Dusk\Media\Presentation;

use Dusk\Media\Infrastructure\MediaLibrary;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Uid\Uuid;
use Throwable;

final readonly class PublicMediaController
{
    public function __construct(private MediaLibrary $library)
    {
    }

    public function __invoke(string $id): Response
    {
        try {
            $file = Uuid::isValid($id, Uuid::FORMAT_RFC_4122) ? $this->library->publishedImage($id) : null;
            if ($file === null) {
                return new Response('Image not found', 404, ['Cache-Control' => 'no-store']);
            }

            return new BinaryFileResponse($file['path'], headers: [
                'Content-Type' => $file['mime'],
                'Cache-Control' => 'no-store',
                'X-Content-Type-Options' => 'nosniff',
                'Content-Security-Policy' => "default-src 'none'; sandbox",
            ], public: false);
        } catch (Throwable) {
            return new Response('Image unavailable', 503, ['Cache-Control' => 'no-store']);
        }
    }
}
