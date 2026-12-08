<?php

declare(strict_types=1);

namespace Dusk\Audit\Infrastructure;

use Doctrine\DBAL\Connection;
use Dusk\Shared\Infrastructure\Database\DatabaseConfig;
use SensitiveParameter;

final class AuditLog
{
    public const string CREATED = 'administrator.created';
    public const string DISABLED = 'administrator.disabled';
    public const string PASSWORD_CHANGED = 'account.password_changed';
    public const string SESSION_REVOKED = 'account.session_revoked';
    public const string SITE_RESTORED = 'backup.site_restored';

    public static function record(
        Connection $transaction,
        #[SensitiveParameter] DatabaseConfig $config,
        string $event,
        string $actor,
        string $target,
    ): void {
        $transaction->executeStatement(
            'INSERT INTO ' . $config->table('audit_events')
            . ' (event, actor, target, occurred_at) VALUES (?, ?, ?, UTC_TIMESTAMP(6))',
            [$event, $actor, $target],
        );
    }
}
