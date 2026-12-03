<?php

declare(strict_types=1);

namespace Dusk\Shared\Infrastructure\Database;

use InvalidArgumentException;
use SensitiveParameter;

final readonly class DatabaseConfig
{
    public function __construct(
        public string $host,
        public int $port,
        public string $name,
        public string $user,
        #[SensitiveParameter]
        public string $password,
        public string $prefix = 'dusk_',
        public ?string $tlsCa = null,
    ) {
        $dnsName = '/\A[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?(?:\.[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?)*\z/i';
        if (strlen($host) > 253 || (!filter_var($host, FILTER_VALIDATE_IP) && !preg_match($dnsName, $host))) {
            throw new InvalidArgumentException('DUSK_DB_HOST must be an IP address or DNS hostname.');
        }
        if ($port < 1 || $port > 65535) {
            throw new InvalidArgumentException('DUSK_DB_PORT must be between 1 and 65535.');
        }
        if (!preg_match('/\A[a-zA-Z0-9_][a-zA-Z0-9_-]{0,63}\z/', $name)) {
            throw new InvalidArgumentException('DUSK_DB_NAME must be a valid database name.');
        }
        if ($user === '' || $password === '' || str_contains($user, "\0") || str_contains($password, "\0")) {
            throw new InvalidArgumentException('DUSK_DB_USER and DUSK_DB_PASSWORD must be set.');
        }
        if (!preg_match('/\A[a-z][a-z0-9_]{0,30}_\z/', $prefix)) {
            throw new InvalidArgumentException('DUSK_DB_PREFIX must use lowercase ASCII and end with an underscore.');
        }
        if ($tlsCa === null && !in_array($host, ['127.0.0.1', '::1', 'localhost'], true)) {
            throw new InvalidArgumentException('A readable DUSK_DB_TLS_CA file is required for remote connections.');
        }
        if ($tlsCa !== null && (!is_file($tlsCa) || !is_readable($tlsCa))) {
            throw new InvalidArgumentException('DUSK_DB_TLS_CA must be a readable file.');
        }
    }

    public static function fromEnvironment(): self
    {
        $port = getenv('DUSK_DB_PORT', true);
        if ($port !== false && !preg_match('/\A[0-9]{1,5}\z/', $port)) {
            throw new InvalidArgumentException('DUSK_DB_PORT must be an integer.');
        }
        $host = getenv('DUSK_DB_HOST', true);
        $prefix = getenv('DUSK_DB_PREFIX', true);
        $tlsCa = getenv('DUSK_DB_TLS_CA', true);

        return new self(
            $host === false ? 'localhost' : $host,
            $port === false ? 3306 : (int) $port,
            (string) getenv('DUSK_DB_NAME', true),
            (string) getenv('DUSK_DB_USER', true),
            (string) getenv('DUSK_DB_PASSWORD', true),
            $prefix === false ? 'dusk_' : $prefix,
            $tlsCa === false ? null : $tlsCa,
        );
    }

    public function table(string $name): string
    {
        if (!preg_match('/\A[a-z][a-z0-9_]*\z/', $name) || strlen($this->prefix . $name) > 64) {
            throw new InvalidArgumentException('Invalid logical database table name.');
        }

        return $this->prefix . $name;
    }
}
