<?php

declare(strict_types=1);

use Doctrine\Migrations\AbstractMigration;
use Dusk\Audit\Migrations\Version20261204000300;
use Dusk\Identity\Migrations\Version20261204000200;
use Dusk\Installer\Migrations\Version20261204000100;

/** @var array<class-string<AbstractMigration>, string> $versions */
$versions = [
    Version20261204000100::class => '68f7df295e8dff6d607194e18a2c0e5499bfe1ab9b7b56253d6b3e988924f1a4',
    Version20261204000200::class => '8cab90b36be63f270fdecd1de96f42ec799aeef6f63b8360cb3ab9dd06ac9e00',
    Version20261204000300::class => 'fd3fc1c78794e61db9a6f02388979a94354ff8fc4f350012d204608e4f925743',
];

return $versions;
