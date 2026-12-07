<?php

declare(strict_types=1);

namespace Dusk\Content\Domain;

use InvalidArgumentException;
use Symfony\Component\Uid\Uuid;

final readonly class ContentBlocks
{
    /** @var list<array{type: string, value: string}> */
    public array $items;

    public function __construct(mixed $input)
    {
        if (!is_array($input) || !array_is_list($input) || count($input) > 16) {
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
            'heading', 'paragraph' => $value !== '' && mb_check_encoding($value, 'UTF-8')
                && mb_strlen($value, 'UTF-8') <= ($type === 'heading' ? 200 : 2000),
            default => false,
        };
    }
}
