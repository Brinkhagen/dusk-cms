<?php

declare(strict_types=1);

namespace Dusk\Shared\Infrastructure\Database;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\DriverManager;
use Doctrine\DBAL\Exception;
use PDO;
use Pdo\Mysql;
use RuntimeException;
use SensitiveParameter;

final class DatabaseConnection
{
    public static function open(#[SensitiveParameter] DatabaseConfig $config): Connection
    {
        $options = [
            PDO::ATTR_TIMEOUT => 5,
            PDO::ATTR_EMULATE_PREPARES => false,
            Mysql::ATTR_MULTI_STATEMENTS => false,
            Mysql::ATTR_LOCAL_INFILE => false,
        ];
        if ($config->tlsCa !== null) {
            $options[Mysql::ATTR_SSL_CA] = $config->tlsCa;
            $options[Mysql::ATTR_SSL_VERIFY_SERVER_CERT] = true;
        }

        $connection = DriverManager::getConnection([
            'driver' => 'pdo_mysql',
            'host' => $config->host,
            'port' => $config->port,
            'dbname' => $config->name,
            'user' => $config->user,
            'password' => $config->password,
            'charset' => 'utf8mb4',
            'driverOptions' => $options,
        ]);

        try {
            $connection->executeStatement("SET time_zone = '+00:00', collation_connection = 'utf8mb4_unicode_ci'");
            if ($config->tlsCa !== null) {
                $cipher = $connection->fetchAssociative("SHOW SESSION STATUS LIKE 'Ssl_cipher'");
                if (!is_string($cipher['Value'] ?? null) || $cipher['Value'] === '') {
                    throw new RuntimeException('An encrypted database connection is required.');
                }
            }
        } catch (Exception) {
            $connection->close();
            throw new RuntimeException('Database connection or session initialization failed.');
        }

        return $connection;
    }
}
