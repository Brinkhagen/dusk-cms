<?php

declare(strict_types=1);

namespace Dusk\Content\Domain;

use InvalidArgumentException;

final readonly class PageDraft
{
    public string $title;

    public function __construct(public string $slug, string $title, public string $body)
    {
        $this->title = trim($title);
        if (
            strlen($slug) > 80 || preg_match('/\A[a-z0-9]+(?:-[a-z0-9]+)*\z/', $slug) !== 1
            || $this->title === '' || !mb_check_encoding([$this->title, $body], 'UTF-8')
            || mb_strlen($this->title, 'UTF-8') > 200 || mb_strlen($body, 'UTF-8') > 8000
        ) {
            throw new InvalidArgumentException('Invalid page draft.');
        }
    }
}
