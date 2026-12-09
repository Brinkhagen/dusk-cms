<?php

declare(strict_types=1);

namespace Dusk\Theme\Domain;

use InvalidArgumentException;
use Symfony\Component\Uid\Uuid;

final readonly class SiteAppearance
{
    public function __construct(
        public string $name = 'DUSK CMS',
        public string $tagline = '',
        public string $mode = 'light',
        public string $palette = 'ink',
        public string $layout = 'product',
        public ?string $logo = null,
    ) {
        if (
            trim($name) === '' || !self::text($name, 80) || !self::text($tagline, 200)
            || !in_array($mode, ['system', 'light', 'dark'], true)
            || !in_array($palette, ['ink', 'paper', 'copper'], true)
            || !in_array($layout, ['grid', 'list', 'showcase', 'product'], true)
            || ($logo !== null && !Uuid::isValid($logo, Uuid::FORMAT_RFC_4122))
        ) {
            throw new InvalidArgumentException('Invalid site appearance.');
        }
    }

    public static function parse(mixed $value): self
    {
        if (
            !is_array($value) || count($value) !== 6 || !array_key_exists('logo', $value)
            || !is_string($name = $value['name'] ?? null) || !is_string($tagline = $value['tagline'] ?? null)
            || !is_string($mode = $value['mode'] ?? null) || !is_string($palette = $value['palette'] ?? null)
            || !is_string($layout = $value['layout'] ?? null)
            || (($logo = $value['logo']) !== null && !is_string($logo))
        ) {
            throw new InvalidArgumentException('Invalid site appearance.');
        }

        return new self(trim($name), trim($tagline), $mode, $palette, $layout, $logo);
    }

    private static function text(string $value, int $limit): bool
    {
        return mb_check_encoding($value, 'UTF-8') && mb_strlen($value, 'UTF-8') <= $limit
            && preg_match('/\p{C}/u', $value) === 0;
    }
}
