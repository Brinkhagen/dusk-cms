<?php

declare(strict_types=1);

namespace Dusk\Installer\Infrastructure;

use Dusk\Shared\Infrastructure\Database\DatabaseConfig;
use Dusk\Shared\Infrastructure\Database\DatabaseConnection;
use SensitiveParameter;

final class DatabasePreflight
{
    /** @return list<'unsupported_server'|'unsupported_collation'|'prefix_in_use'> */
    public function failures(#[SensitiveParameter] DatabaseConfig $config): array
    {
        $connection = DatabaseConnection::open($config);
        try {
            $server = $connection->fetchAssociative(
                'SELECT VERSION() AS server_version, @@collation_database AS database_collation'
            );
            $version = $server['server_version'] ?? null;
            $failures = [];
            if (!is_string($version) || !self::supportsVersion($version)) {
                $failures[] = 'unsupported_server';
            }
            if (($server['database_collation'] ?? null) !== 'utf8mb4_unicode_ci') {
                $failures[] = 'unsupported_collation';
            }
            $existing = $connection->fetchOne(
                'SELECT 1 FROM information_schema.TABLES'
                . ' WHERE TABLE_SCHEMA = DATABASE() AND LEFT(TABLE_NAME, CHAR_LENGTH(?)) = ? LIMIT 1',
                [$config->prefix, $config->prefix],
            );
            if ($existing !== false) {
                $failures[] = 'prefix_in_use';
            }

            return $failures;
        } finally {
            $connection->close();
        }
    }

    private static function supportsVersion(string $version): bool
    {
        if (stripos($version, 'MariaDB') !== false) {
            return preg_match('/\A(?:5\.5\.5-)?11\.4\.[0-9]+(?:\z|[-+])/', $version) === 1;
        }

        return preg_match('/\A8\.4\.[0-9]+(?:\z|[-+])/', $version) === 1;
    }
}
