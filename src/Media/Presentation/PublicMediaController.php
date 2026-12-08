<?php

declare(strict_types=1);

namespace Dusk\Media\Presentation;

use Dusk\Media\Infrastructure\MediaLibrary;
use Dusk\Theme\Infrastructure\SiteIdentity;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Uid\Uuid;
use Throwable;

final readonly class PublicMediaController
{
    public function __construct(private MediaLibrary $library, private SiteIdentity $identity)
    {
    }

    public function __invoke(?string $id = null): Response
    {
        try {
            $logo = $id === null ? $this->identity->appearance()->logo : null;
            $file = $logo === null ? null : $this->library->image($logo);
            if ($id !== null && Uuid::isValid($id, Uuid::FORMAT_RFC_4122)) {
                $file = $this->library->publishedImage($id);
            }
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
