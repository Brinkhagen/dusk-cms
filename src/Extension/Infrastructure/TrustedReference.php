<?php

declare(strict_types=1);

namespace Dusk\Extension\Infrastructure;

use Doctrine\DBAL\Connection;
use Dusk\Audit\Infrastructure\AuditLog;
use Dusk\Extension\Bundled\TrustedCredit\TrustedCredit;
use Dusk\Extension\Domain\RestrictedManifest;
use Dusk\Shared\Infrastructure\Database\DatabaseConfigFile;
use Dusk\Shared\Infrastructure\Database\DatabaseConnection;
use DomainException;
use RuntimeException;
use Throwable;

final readonly class TrustedReference
{
    private const string ID = 'brinkhagen.trusted-credit';

    public function __construct(private DatabaseConfigFile $configuration)
    {
    }

    /** @return array{enabled: bool, revision: int, fingerprint: string, requiresApproval: bool} */
    public function current(): array
    {
        [$revision, $approved] = $this->storedApproval();
        $fingerprint = $this->fingerprint();
        $enabled = $approved !== null && hash_equals($fingerprint, $approved);

        return [
            'enabled' => $enabled,
            'revision' => $revision,
            'fingerprint' => $fingerprint,
            'requiresApproval' => $approved !== null && !$enabled,
        ];
    }

    /** @return array{int, string|null} */
    private function storedApproval(): array
    {
        $config = $this->configuration->resolve();
        $connection = DatabaseConnection::open($config);
        try {
            $table = $config->table('extension_trusted_reference');
            $row = $connection->fetchAssociative(
                "SELECT revision, approved_digest FROM $table WHERE id = 1",
            );
            if (
                $row === false || !is_numeric($row['revision'])
                || ($row['approved_digest'] !== null && !is_string($row['approved_digest']))
            ) {
                throw new RuntimeException('Invalid trusted extension state.');
            }

            return [(int) $row['revision'], $row['approved_digest']];
        } finally {
            $connection->close();
        }
    }

    public function change(int $revision, ?string $approval, bool $acknowledged, string $owner): bool
    {
        if ($approval !== null && (!$acknowledged || !hash_equals($this->fingerprint(), $approval))) {
            throw new DomainException('The current trusted PHP build requires explicit approval.');
        }
        $config = $this->configuration->resolve();
        $table = $config->table('extension_trusted_reference');
        $connection = DatabaseConnection::open($config);
        try {
            return $connection->transactional(static function (Connection $session) use (
                $config,
                $table,
                $revision,
                $approval,
                $owner,
            ): bool {
                $changed = $session->executeStatement(
                    "UPDATE $table SET approved_digest = ?, revision = revision + 1 WHERE id = 1 AND revision = ?",
                    [$approval, $revision],
                );
                if ($changed !== 1) {
                    return false;
                }
                AuditLog::record(
                    $session,
                    $config,
                    $approval === null ? 'extension.trusted_disabled' : 'extension.trusted_approved',
                    $owner,
                    self::ID,
                );

                return true;
            });
        } finally {
            $connection->close();
        }
    }

    public function credit(): ?string
    {
        try {
            // Approved release code deliberately executes in the PHP worker's trust boundary.
            [, $approved] = $this->storedApproval();

            return $approved !== null && hash_equals($this->fingerprint(), $approved)
                ? new TrustedCredit()->text()
                : null;
        } catch (Throwable) {
            return null;
        }
    }

    private function fingerprint(): string
    {
        $directory = dirname(__DIR__) . '/Bundled/TrustedCredit';
        $manifest = $directory . '/dusk.json';
        $source = $directory . '/TrustedCredit.php';
        $fields = is_readable($manifest) ? file_get_contents($manifest, length: 4097) : false;
        $codeHash = is_readable($source) ? hash_file('sha256', $source) : false;
        if ($fields === false || strlen($fields) > 4096 || $codeHash === false) {
            throw new RuntimeException('The shipped trusted extension is unavailable.');
        }
        $data = json_decode($fields, true, depth: 4, flags: JSON_THROW_ON_ERROR);
        if (
            !is_array($data) || count($data) !== 7
            || ($data['schema'] ?? null) !== 1 || ($data['id'] ?? null) !== self::ID
            || ($data['kind'] ?? null) !== 'trusted-php' || ($data['api'] ?? null) !== 1
            || ($data['entry'] ?? null) !== 'TrustedCredit.php'
            || ($data['capabilities'] ?? null) !== ['theme.public_credit']
            || !is_string($data['version'] ?? null)
            || !RestrictedManifest::validVersion($data['version'])
        ) {
            throw new RuntimeException('Invalid shipped trusted extension manifest.');
        }

        return hash('sha256', $codeHash . ':' . $fields);
    }
}
