<?php

declare(strict_types=1);

namespace Dusk\Content\Domain;

enum ContentLanguage: string
{
    case English = 'en';
    case German = 'de';

    public function prefix(): string
    {
        return $this === self::English ? '' : '/de';
    }

    public function other(): self
    {
        return $this === self::English ? self::German : self::English;
    }

    public function documentPath(ContentKind $kind, string $slug): string
    {
        return $this->prefix() . ($kind === ContentKind::Post ? '/posts/' : '/pages/') . rawurlencode($slug);
    }
}
