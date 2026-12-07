<?php

declare(strict_types=1);

namespace Dusk\Theme\Domain;

enum ThemeView: string
{
    case Home = 'home';
    case Document = 'document';
    case Posts = 'posts';
}
