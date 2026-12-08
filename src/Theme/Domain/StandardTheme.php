<?php

declare(strict_types=1);

namespace Dusk\Theme\Domain;

enum StandardTheme: string
{
    case Default = 'brinkhagen.default';
    case Horizon = 'brinkhagen.horizon';
    case Studio = 'brinkhagen.studio';
    case Journal = 'brinkhagen.journal';

    public function stylesheet(): ?string
    {
        return match ($this) {
            self::Default => null,
            self::Horizon => '/styles/horizon.css',
            self::Studio => '/styles/studio.css',
            self::Journal => '/styles/journal.css',
        };
    }

    /** @return array{mode: string, palette: string, layout: string} */
    public function defaults(): array
    {
        return [
            'mode' => 'system',
            'palette' => 'ink',
            'layout' => $this === self::Journal ? 'list' : 'grid',
        ];
    }
}
