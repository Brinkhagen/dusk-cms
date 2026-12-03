<?php

declare(strict_types=1);

namespace Dusk\Platform;

/**
 * Initial runtime capability probe, not a production hosting certification.
 * The pure function is intentionally independent of the future Symfony kernel.
 *
 * @param list<string> $extensions
 * @return list<string>
 */
function missingRequirements(int $versionId, array $extensions, bool $argon2id): array
{
    $missing = [];
    if ($versionId < 80500 || $versionId >= 90000) {
        $missing[] = 'PHP 8.5 or newer in the PHP 8.x series is required.';
    }

    $loaded = array_fill_keys(array_map('strtolower', $extensions), true);
    foreach (['ctype', 'dom', 'fileinfo', 'filter', 'intl', 'mbstring', 'openssl', 'pdo', 'pdo_mysql', 'session', 'sodium', 'xml', 'zip'] as $required) {
        if (!isset($loaded[$required])) {
            $missing[] = 'Missing PHP extension: ' . $required;
        }
    }

    if (!$argon2id) {
        $missing[] = 'Argon2id password hashing support is required.';
    }

    return $missing;
}
