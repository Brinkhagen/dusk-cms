<?php

declare(strict_types=1);

namespace Dusk\Content\Domain;

use InvalidArgumentException;

final readonly class SeoFields
{
    public string $title;
    public string $description;

    public function __construct(string $title = '', string $description = '', public bool $index = true)
    {
        $this->title = trim($title);
        $this->description = trim($description);
        if (!self::validText($this->title, 120) || !self::validText($this->description, 320)) {
            throw new InvalidArgumentException('Invalid search metadata.');
        }
    }

    public static function parse(mixed $input): self
    {
        if (
            !is_array($input) || count($input) !== 3 || !is_string($title = $input['title'] ?? null)
            || !is_string($description = $input['description'] ?? null) || !is_bool($index = $input['index'] ?? null)
        ) {
            throw new InvalidArgumentException('Invalid search metadata.');
        }

        return new self($title, $description, $index);
    }

    private static function validText(string $value, int $maxLength): bool
    {
        return mb_check_encoding($value, 'UTF-8') && mb_strlen($value, 'UTF-8') <= $maxLength
            && preg_match('/\p{C}/u', $value) === 0;
    }
}
