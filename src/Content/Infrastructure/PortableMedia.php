<?php

declare(strict_types=1);

namespace Dusk\Content\Infrastructure;

use Dusk\Content\Domain\ContentBlocks;
use Dusk\Media\Infrastructure\MediaLibrary;
use InvalidArgumentException;
use Symfony\Component\Uid\Uuid;

final readonly class PortableMedia
{
    public const int MAX_BODY_BYTES = 3_145_728;

    public function __construct(private MediaLibrary $media)
    {
    }

    /** @param list<array{type: string, value: string, alt: string}> $blocks
     *  @return list<array{id: string, alt: string, sha256: string, base64: string}>|null
     */
    public function export(array $blocks): ?array
    {
        $size = 0;
        $assets = [];
        foreach ($blocks as $block) {
            $id = $block['value'];
            if ($block['type'] !== 'image' || isset($assets[$id])) {
                continue;
            }
            $asset = $this->media->portableImage($id);
            if ($asset === null) {
                return null;
            }
            $size += strlen($asset['bytes']);
            if ($size > MediaLibrary::MAX_BYTES) {
                return null;
            }
            $assets[$id] = [
                'id' => $id,
                'alt' => $asset['alt'],
                'sha256' => $asset['sha256'],
                'base64' => base64_encode($asset['bytes']),
            ];
        }

        return array_values($assets);
    }

    /** @return array<string, array{alt: string, bytes: string}> */
    public function parse(mixed $value, ContentBlocks $blocks): array
    {
        if (!is_array($value) || !array_is_list($value) || $value === [] || count($value) > count($blocks->items)) {
            throw new InvalidArgumentException('Invalid portable image inventory.');
        }
        $references = [];
        foreach ($blocks->items as $item) {
            if ($item['type'] === 'image') {
                $references[$item['value']] = true;
            }
        }
        $size = 0;
        $images = [];
        foreach ($value as $asset) {
            if (
                !is_array($asset) || count($asset) !== 4
                || !is_string($id = $asset['id'] ?? null) || !Uuid::isValid($id, Uuid::FORMAT_RFC_4122)
                || !isset($references[$id]) || isset($images[$id])
                || !is_string($alt = $asset['alt'] ?? null)
                || !is_string($digest = $asset['sha256'] ?? null) || preg_match('/\A[0-9a-f]{64}\z/', $digest) !== 1
                || !is_string($encoded = $asset['base64'] ?? null) || $encoded === ''
            ) {
                throw new InvalidArgumentException('Invalid portable image inventory.');
            }
            $bytes = base64_decode($encoded, true);
            if (
                $bytes === false || base64_encode($bytes) !== $encoded
                || !hash_equals($digest, hash('sha256', $bytes))
            ) {
                throw new InvalidArgumentException('Invalid portable image data.');
            }
            $size += strlen($bytes);
            if ($size > MediaLibrary::MAX_BYTES) {
                throw new InvalidArgumentException('Portable image data exceeds its size limit.');
            }
            $images[$id] = ['alt' => $alt, 'bytes' => $bytes];
        }
        if (count($references) !== count($images)) {
            throw new InvalidArgumentException('Incomplete portable image inventory.');
        }

        return $images;
    }
}
