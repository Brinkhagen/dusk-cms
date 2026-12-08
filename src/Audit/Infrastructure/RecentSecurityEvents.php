<?php

declare(strict_types=1);

namespace Dusk\Audit\Infrastructure;

use Doctrine\DBAL\ArrayParameterType;
use Dusk\Shared\Infrastructure\Database\DatabaseConfigFile;
use Dusk\Shared\Infrastructure\Database\DatabaseConnection;
use RuntimeException;

final readonly class RecentSecurityEvents
{
    /** @var list<string> */
    private const array EVENTS = [
        AuditLog::CREATED,
        AuditLog::DISABLED,
        AuditLog::PASSWORD_CHANGED,
        AuditLog::SESSION_REVOKED,
        AuditLog::SITE_RESTORED,
        'extension.enabled',
        'extension.disabled',
        'extension.package_registered',
        'extension.package_install',
        'extension.package_activate',
        'extension.package_deactivate',
        'extension.package_uninstall',
        'extension.package_remove',
        'extension.trusted_approved',
        'extension.trusted_disabled',
        'extension.reviewed_approved',
        'extension.reviewed_disabled',
    ];

    public function __construct(private DatabaseConfigFile $configuration)
    {
    }

    /** @return list<array{type: string, occurredAt: string}> */
    public function recent(): array
    {
        $config = $this->configuration->resolve();
        $connection = DatabaseConnection::open($config);
        try {
            $table = $config->table('audit_events');
            $rows = $connection->fetchAllAssociative(
                "SELECT event, occurred_at FROM $table WHERE event IN (?) ORDER BY id DESC LIMIT 20",
                [self::EVENTS],
                [ArrayParameterType::STRING],
            );
        } finally {
            $connection->close();
        }

        $events = [];
        foreach ($rows as $row) {
            $type = $row['event'];
            $time = $row['occurred_at'];
            if (
                !is_string($type) || !in_array($type, self::EVENTS, true) || !is_string($time)
                || preg_match('/\A[0-9]{4}-[0-9]{2}-[0-9]{2} [0-9]{2}:[0-9]{2}:[0-9]{2}(?:\.[0-9]{6})?\z/', $time) !== 1
            ) {
                throw new RuntimeException('Unexpected security audit record.');
            }
            $events[] = ['type' => $type, 'occurredAt' => str_replace(' ', 'T', substr($time, 0, 23)) . 'Z'];
        }

        return $events;
    }
}
