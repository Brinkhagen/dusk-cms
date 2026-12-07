<?php

declare(strict_types=1);

namespace Dusk\Extension\Infrastructure;

use Closure;
use Doctrine\DBAL\Connection;
use DomainException;
use Dusk\Audit\Infrastructure\AuditLog;
use Dusk\Extension\Domain\RestrictedManifest;
use Dusk\Extension\Domain\ReviewedPhpPackage;
use Dusk\Shared\Infrastructure\Database\DatabaseConfigFile;
use Dusk\Shared\Infrastructure\Database\DatabaseConnection;
use RuntimeException;
use Throwable;

/**
 * @phpstan-type Approvals array<string, array{archive: string, fingerprint: string, publisher: string}>
 */
final readonly class ReviewedPhpExtensions
{
    public function __construct(private DatabaseConfigFile $configuration, private ReviewedDeployment $deployment)
    {
    }

    /** @return array{revision: int, paused: bool, packages: list<array<string, mixed>>, enabled: Approvals} */
    public function listing(): array
    {
        $config = $this->configuration->resolve();
        $connection = DatabaseConnection::open($config);
        try {
            [$revision, $enabled] = $this->state($connection, $config->table('extension_reviewed_php'));
        } finally {
            $connection->close();
        }
        $packages = [];
        foreach ($this->deployment->inventory() as $package) {
            unset($package['entry']);
            $packages[] = $package;
        }

        return ['revision' => $revision, 'paused' => self::paused(), 'packages' => $packages, 'enabled' => $enabled];
    }

    public function change(
        int $revision,
        string $id,
        ?string $archive,
        ?string $fingerprint,
        bool $acknowledged,
        string $owner,
    ): bool {
        $publisher = null;
        if ($archive !== null) {
            $package = $this->deployment->lookup($archive);
            if (
                !$acknowledged || self::paused() || $package === null || !$package['compatible']
                || $id !== $package['id'] || $fingerprint !== $package['fingerprint']
            ) {
                throw new DomainException('The exact compatible reviewed package requires approval.');
            }
            $publisher = $package['publisher'];
        }

        $config = $this->configuration->resolve();
        $table = $config->table('extension_reviewed_php');
        $connection = DatabaseConnection::open($config);
        try {
            return $connection->transactional(function (Connection $session) use (
                $config,
                $table,
                $revision,
                $id,
                $archive,
                $fingerprint,
                $publisher,
                $owner,
            ): bool {
                [$current, $approvals] = $this->state($session, $table, lock: true);
                if ($revision !== $current) {
                    return false;
                }
                if ($archive === null) {
                    if (!isset($approvals[$id])) {
                        return false;
                    }
                    unset($approvals[$id]);
                } else {
                    if (!isset($approvals[$id]) && count($approvals) >= ReviewedPhpPackage::PACKAGE_LIMIT) {
                        throw new DomainException('Too many reviewed packages are enabled.');
                    }
                    if (isset($approvals[$id]) && $approvals[$id]['publisher'] !== $publisher) {
                        throw new DomainException('Revoke the current publisher approval before changing publishers.');
                    }
                    $approvals[$id] = ['archive' => $archive, 'fingerprint' => $fingerprint, 'publisher' => $publisher];
                }
                $session->update($table, [
                    'revision' => $revision + 1,
                    'approvals' => json_encode($approvals, JSON_THROW_ON_ERROR),
                ], ['id' => 1]);
                AuditLog::record(
                    $session,
                    $config,
                    $archive === null ? 'extension.reviewed_disabled' : 'extension.reviewed_approved',
                    $owner,
                    $id,
                );

                return true;
            });
        } finally {
            $connection->close();
        }
    }

    /** @return list<string> */
    public function credits(): array
    {
        if (self::paused()) {
            return [];
        }
        try {
            $config = $this->configuration->resolve();
            $connection = DatabaseConnection::open($config);
            try {
                [, $approvals] = $this->state($connection, $config->table('extension_reviewed_php'));
            } finally {
                $connection->close();
            }
        } catch (Throwable) {
            return [];
        }

        $credits = [];
        foreach ($approvals as $id => $approval) {
            $package = $this->deployment->lookup($approval['archive']);
            if (
                $package !== null && $id === $package['id'] && $package['compatible']
                && hash_equals($approval['fingerprint'], $package['fingerprint'])
                && hash_equals($approval['publisher'], $package['publisher'])
            ) {
                $credit = $this->credit($package['entry']);
                if ($credit !== null) {
                    $credits[] = $credit;
                }
            }
        }

        return $credits;
    }

    private function credit(string $path): ?string
    {
        // This path belongs to the reviewed release tree. PHP runs with full worker privileges.
        // Capture accidental direct output and handle ordinary exceptions while leaving admin independent.
        $level = ob_get_level();
        ob_start();
        try {
            $factory = (static fn (string $file): mixed => require $file)($path);
            $result = $factory instanceof Closure ? $factory() : null;
            if (
                !is_string($result) || strlen($result) > 1024 || !mb_check_encoding($result, 'UTF-8')
                || mb_strlen($result, 'UTF-8') > 240 || preg_match('/\p{C}/u', $result) !== 0 || trim($result) === ''
                || ob_get_level() !== $level + 1 || ob_get_length() !== 0
            ) {
                return null;
            }

            return $result;
        } catch (Throwable) {
            return null;
        } finally {
            while (ob_get_level() > $level && ob_end_clean()) {
                // Return to the output level the host established.
            }
        }
    }

    private static function paused(): bool
    {
        return getenv('DUSK_DISABLE_EXTERNAL_TRUSTED', true) === '1';
    }

    /** @return array{int, Approvals} */
    private function state(Connection $connection, string $table, bool $lock = false): array
    {
        $row = $connection->fetchAssociative("SELECT revision, approvals FROM $table WHERE id = 1"
            . ($lock ? ' FOR UPDATE' : ''));
        if ($row === false || !is_numeric($row['revision']) || !is_string($row['approvals'])) {
            throw new RuntimeException('Invalid reviewed extension state.');
        }
        $data = json_decode($row['approvals'], true, depth: 4, flags: JSON_THROW_ON_ERROR);
        if (!is_array($data) || count($data) > ReviewedPhpPackage::PACKAGE_LIMIT) {
            throw new RuntimeException('Invalid reviewed extensions approval record.');
        }
        $approvals = [];
        foreach ($data as $id => $item) {
            if (
                !is_string($id) || !RestrictedManifest::validId($id) || !is_array($item) || count($item) !== 3
                || !is_string($archive = $item['archive'] ?? null) || !ReviewedDeployment::isDigest($archive)
                || !is_string($fingerprint = $item['fingerprint'] ?? null)
                || !ReviewedDeployment::isDigest($fingerprint)
                || !is_string($publisher = $item['publisher'] ?? null)
                || !ReviewedDeployment::isDigest($publisher)
            ) {
                throw new RuntimeException('Invalid approved reviewed extension.');
            }
            $approvals[$id] = ['archive' => $archive, 'fingerprint' => $fingerprint, 'publisher' => $publisher];
        }

        return [(int) $row['revision'], $approvals];
    }
}
