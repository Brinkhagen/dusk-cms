<?php

declare(strict_types=1);

namespace Dusk\Content\Domain;

enum ContentKind: string
{
    case Page = 'page';
    case Post = 'post';
}
