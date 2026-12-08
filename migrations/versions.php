<?php

declare(strict_types=1);

use Doctrine\Migrations\AbstractMigration;
use Dusk\Audit\Migrations\Version20261204000300;
use Dusk\Content\Migrations\Version20261205000100;
use Dusk\Content\Migrations\Version20261206000100;
use Dusk\Content\Migrations\Version20261206000200;
use Dusk\Content\Migrations\Version20261206000400;
use Dusk\Content\Migrations\Version20261208000200;
use Dusk\Extension\Migrations\Version20261207000100;
use Dusk\Extension\Migrations\Version20261207000200;
use Dusk\Extension\Migrations\Version20261207000300;
use Dusk\Extension\Migrations\Version20261207000400;
use Dusk\Extension\Migrations\Version20261208000100;
use Dusk\Identity\Migrations\Version20261204000200;
use Dusk\Identity\Migrations\Version20261208000500;
use Dusk\Installer\Migrations\Version20261204000100;
use Dusk\Media\Migrations\Version20261206000300;
use Dusk\Theme\Migrations\Version20261206000500;
use Dusk\Theme\Migrations\Version20261208000300;
use Dusk\Theme\Migrations\Version20261208000400;

/** @var array<class-string<AbstractMigration>, string> $versions */
$versions = [
    Version20261204000100::class => '68f7df295e8dff6d607194e18a2c0e5499bfe1ab9b7b56253d6b3e988924f1a4',
    Version20261204000200::class => '8cab90b36be63f270fdecd1de96f42ec799aeef6f63b8360cb3ab9dd06ac9e00',
    Version20261204000300::class => 'fd3fc1c78794e61db9a6f02388979a94354ff8fc4f350012d204608e4f925743',
    Version20261205000100::class => 'd9210a373aad431c6831258701a9d5b1f45b90ea42e88c4a7cbf7db27075a822',
    Version20261206000100::class => 'a38867daad28b9dcfb49770bc5b1dc2ff1502f3290aad9b59b19a43e2f19ff5a',
    Version20261206000200::class => 'c1fa2c0d3e4457d17b00d47893edcfe07ceb62c512351ad7bb46551a822d034f',
    Version20261206000300::class => 'fdfe9c03fc794edf58c0143f4c8a8710d7e7292c945eecf474ec34be35170407',
    Version20261206000400::class => '4028d26a9e7f5260db7481f72c9905a89845053b88812b47c18c750597c189dd',
    Version20261206000500::class => '7b09d86195dc68effec97f0de4f396c57240d9e93161a521e4513699215198af',
    Version20261207000100::class => 'd13a525db3c2c4f5bb32b35a67dd78b0582f3afabd54fbe6cd246c6384390b1e',
    Version20261207000200::class => '4f6e0b1accdebfc80f58ce4814c735012bd49673de1b6d920a68232b40e6d187',
    Version20261207000300::class => '73480405cee284bd0b79d6dad6e2d1e470a7f25b0836257da338bf55422f0307',
    Version20261207000400::class => '57b651a795e4c729d376adb4f03f220cf326f8c06b619e8c20df6e443cfe1290',
    Version20261208000100::class => '35b9eaa890c66d822c3ff397225b2ab8e48ed697096edb1bb74c0c44c6008353',
    Version20261208000200::class => '3c19eaac69506ec4aea641fc4a3c5258b03bc8adb19f1bb8041d382e66826635',
    Version20261208000300::class => '3dbd04a9a397c4e275e005f59a186d751ae75350dfc8c8057a378fedb0950abf',
    Version20261208000400::class => '26cd2a6c74f746590287afb49a74ae5eaaa3567495b06c45e252c285e09ea300',
    Version20261208000500::class => '2821d95b92ab04fa9d3dec2e05b80eafda030786da07e7205e56697107a090dc',
];

return $versions;
