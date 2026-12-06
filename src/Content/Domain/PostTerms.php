<?php

declare(strict_types=1);

namespace Dusk\Content\Domain;

use InvalidArgumentException;

final readonly class PostTerms
{
    public string $category;
    /** @var list<string> */
    public array $tags;

    public function __construct(string $category, string $tags)
    {
        $this->category = trim($category);
        $parsed = trim($tags) === '' ? [] : array_map(trim(...), explode(',', $tags));
        if (($this->category !== '' && !self::validSlug($this->category)) || count($parsed) > 8) {
            throw new InvalidArgumentException('Invalid post classification.');
        }
        foreach ($parsed as $tag) {
            if (!self::validSlug($tag)) {
                throw new InvalidArgumentException('Invalid tag.');
            }
        }
        $parsed = array_values(array_unique($parsed));
        sort($parsed, SORT_STRING);
        $this->tags = $parsed;
    }

    public static function validSlug(string $slug): bool
    {
        return strlen($slug) <= 64 && preg_match('/\A[a-z0-9]+(?:-[a-z0-9]+)*\z/', $slug) === 1;
    }
}
