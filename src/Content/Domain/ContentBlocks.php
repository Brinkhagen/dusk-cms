<?php

declare(strict_types=1);

namespace Dusk\Content\Domain;

use InvalidArgumentException;
use Symfony\Component\Uid\Uuid;

final readonly class ContentBlocks
{
    public const int MAX_BLOCKS = 80;
    public const int MAX_LINK_BYTES = 2048;
    /** @var list<array{type: string, value: string}> */
    public array $items;

    public function __construct(mixed $input)
    {
        if (!is_array($input) || !array_is_list($input) || count($input) > self::MAX_BLOCKS) {
            throw new InvalidArgumentException('Invalid content blocks.');
        }
        $items = [];
        foreach ($input as $block) {
            if (
                !is_array($block) || count($block) !== 2
                || !is_string($block['type'] ?? null) || !is_string($block['value'] ?? null)
            ) {
                throw new InvalidArgumentException('Invalid content block.');
            }
            $type = $block['type'];
            $value = trim($block['value']);
            if (!self::valid($type, $value)) {
                throw new InvalidArgumentException('Unsupported content block.');
            }
            $items[] = ['type' => $type, 'value' => $value];
        }
        $this->items = $items;
    }

    private static function valid(string $type, string $value): bool
    {
        return match ($type) {
            'image' => Uuid::isValid($value, Uuid::FORMAT_RFC_4122),
            'hero', 'heading', 'subheading', 'paragraph' => $value !== '' && mb_check_encoding($value, 'UTF-8')
                && mb_strlen($value, 'UTF-8') <= ($type === 'paragraph' ? 2000 : 200),
            'link' => self::isPublicLink($value),
            default => false,
        };
    }

    public static function isPublicLink(string $value): bool
    {
        if (
            !mb_check_encoding($value, 'UTF-8')
            || preg_match('~\A[^\p{C}]{1,120}\n([^\p{C}]+)\z~u', $value, $parts) !== 1
        ) {
            return false;
        }
        $path = $parts[1];
        if (strlen($path) > self::MAX_LINK_BYTES) {
            return false;
        }

        return preg_match('~\A(?:/de)?/(?:pages/[a-z0-9-]+|posts(?:/[a-z0-9-]+)?)?\z~', $path) === 1
            || preg_match('~\Ahttps://(?:[a-z0-9-]+\.)+[a-z]{2,}(?:/[a-zA-Z0-9_./\x7e\x2d]*)?\z~D', $path) === 1;
    }
}
