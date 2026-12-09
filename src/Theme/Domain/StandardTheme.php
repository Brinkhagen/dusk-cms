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

    public function view(ThemeView $view): ?string
    {
        $folder = match ($this) {
            self::Default => null,
            self::Horizon => 'horizon',
            self::Studio => 'studio',
            self::Journal => 'journal',
        };

        return $folder === null ? null : $folder . '/' . $view->value . '.html.twig';
    }

    /** @return array{mode: string, palette: string, layout: string} */
    public function defaults(): array
    {
        return [
            'mode' => 'light',
            'palette' => 'ink',
            'layout' => match ($this) {
                self::Default => 'product',
                self::Journal => 'list',
                default => 'grid',
            },
        ];
    }
}
