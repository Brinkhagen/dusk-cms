<?php

declare(strict_types=1);

require __DIR__ . '/../tools/platform/requirements.php';

use function Dusk\Platform\missingRequirements;

/** @param list<string> $expected @param list<string> $actual */
function expectSame(array $expected, array $actual, string $case): void
{
    if ($expected !== $actual) {
        fwrite(STDERR, $case . ' failed: ' . json_encode($actual) . PHP_EOL);
        exit(1);
    }
}

$complete = ['ctype', 'dom', 'fileinfo', 'filter', 'intl', 'mbstring', 'openssl', 'PDO', 'pdo_mysql', 'session', 'sodium', 'xml', 'zip'];
expectSame([], missingRequirements(80500, $complete, true), 'supported PHP 8.5');
expectSame([], missingRequirements(80600, $complete, true), 'PHP 8.6 candidate');
expectSame(['PHP 8.5 or newer in the PHP 8.x series is required.'], missingRequirements(80499, $complete, true), 'older PHP');
expectSame(['PHP 8.5 or newer in the PHP 8.x series is required.'], missingRequirements(90000, $complete, true), 'untested PHP major');
$withoutDb = array_values(array_filter($complete, static fn (string $extension): bool => $extension !== 'pdo_mysql'));
expectSame(['Missing PHP extension: pdo_mysql'], missingRequirements(80500, $withoutDb, true), 'missing database driver');
expectSame(['Argon2id password hashing support is required.'], missingRequirements(80500, $complete, false), 'missing password algorithm');
expectSame([
    'PHP 8.5 or newer in the PHP 8.x series is required.',
    'Missing PHP extension: pdo_mysql',
    'Argon2id password hashing support is required.',
], missingRequirements(80400, $withoutDb, false), 'combined failures');

fwrite(STDOUT, "7 synthetic platform requirement cases passed.\n");
