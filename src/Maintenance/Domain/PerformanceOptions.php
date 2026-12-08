<?php

declare(strict_types=1);

namespace Dusk\Maintenance\Domain;

use InvalidArgumentException;
use JsonSerializable;

final readonly class PerformanceOptions implements JsonSerializable
{
    public function __construct(
        public int $revision,
        public bool $renderCache,
        public bool $revalidation,
        public bool $timing,
    ) {
    }

    public static function read(mixed $value): self
    {
        if (
            !is_array($value) || count($value) !== 4
            || !is_int($revision = $value['revision'] ?? null) || $revision < 0 || $revision >= PHP_INT_MAX
            || !is_bool($cache = $value['renderCache'] ?? null)
            || !is_bool($revalidation = $value['revalidation'] ?? null)
            || !is_bool($timing = $value['timing'] ?? null)
        ) {
            throw new InvalidArgumentException('Invalid performance options.');
        }

        return new self($revision, $cache, $revalidation, $timing);
    }

    /** @return array{revision: int, renderCache: bool, revalidation: bool, timing: bool} */
    public function jsonSerialize(): array
    {
        return [
            'revision' => $this->revision, 'renderCache' => $this->renderCache,
            'revalidation' => $this->revalidation, 'timing' => $this->timing,
        ];
    }
}
