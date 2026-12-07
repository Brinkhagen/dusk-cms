<?php

declare(strict_types=1);

namespace Dusk\Extension\Infrastructure;

use Dusk\Extension\Bundled\ReadingTime\ReadingTime;
use JsonException;

final class ReadingTimeExtension
{
    /** @param list<string> $publishedText */
    public function minutes(array $publishedText): ?int
    {
        $manifest = dirname(__DIR__) . '/Bundled/ReadingTime/dusk.json';
        $source = is_readable($manifest) ? file_get_contents($manifest, length: 4097) : false;

        return $source !== false && self::allowsPublishedText($source)
            ? new ReadingTime()->minutes($publishedText)
            : null;
    }

    public static function allowsPublishedText(string $manifest): bool
    {
        if (strlen($manifest) > 4096) {
            return false;
        }
        try {
            $data = json_decode($manifest, true, 8, JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            return false;
        }

        return is_array($data) && count($data) === 4 && ($data['api'] ?? null) === 1
            && ($data['id'] ?? null) === 'brinkhagen.reading-time'
            && ($data['kind'] ?? null) === 'restricted'
            && ($data['capabilities'] ?? null) === ['content.published_text'];
    }
}
