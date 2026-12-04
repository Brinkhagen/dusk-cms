<?php

declare(strict_types=1);

namespace Dusk\Shared\Infrastructure\Platform;

final class RuntimeRequirements
{
    /** @return list<string> */
    public static function current(): array
    {
        return self::missing(PHP_VERSION_ID, get_loaded_extensions(), in_array('argon2id', password_algos(), true));
    }

    /**
     * @param list<string> $extensions
     * @return list<string>
     */
    public static function missing(int $versionId, array $extensions, bool $argon2id): array
    {
        $missing = [];
        if ($versionId < 80500 || $versionId >= 90000) {
            $missing[] = 'PHP 8.5 or newer in the PHP 8.x series is required.';
        }

        $loaded = array_fill_keys(array_map('strtolower', $extensions), true);
        $requiredExtensions = [
            'ctype', 'dom', 'fileinfo', 'filter', 'intl', 'mbstring', 'openssl',
            'pdo', 'pdo_mysql', 'session', 'sodium', 'xml', 'zip',
        ];
        foreach ($requiredExtensions as $required) {
            if (!isset($loaded[$required])) {
                $missing[] = 'Missing PHP extension: ' . $required;
            }
        }

        if (!$argon2id) {
            $missing[] = 'Argon2id password hashing support is required.';
        }

        return $missing;
    }
}
