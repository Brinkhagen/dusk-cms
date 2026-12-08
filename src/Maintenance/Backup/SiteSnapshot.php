<?php

declare(strict_types=1);

namespace Dusk\Maintenance\Backup;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\TransactionIsolationLevel;
use Dusk\Audit\Infrastructure\AuditLog;
use Dusk\Installer\Infrastructure\SetupAuthorization;
use Dusk\Media\Infrastructure\MediaLibrary;
use Dusk\Shared\Infrastructure\Database\DatabaseConfig;
use Dusk\Shared\Infrastructure\Database\DatabaseConfigFile;
use Dusk\Shared\Infrastructure\Database\DatabaseConnection;
use Dusk\Theme\Domain\SiteAppearance;
use InvalidArgumentException;
use RuntimeException;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\Uid\Uuid;

/**
 * @phpstan-type Row array<string, int|string|null>
 * @phpstan-type Rows array<string, list<Row>>
 * @phpstan-type Snapshot array{tables: Rows, media: array<string, string>}
 */
final readonly class SiteSnapshot
{
    // Foreign key parents first. Identity, executable approvals and the migration ledger are installation state.
    private const array TABLES = [
        'content_items', 'content_translations', 'content_revisions', 'media_assets',
        'content_terms', 'content_revision_terms', 'content_revision_blocks', 'content_revision_seo', 'content_trash',
        'theme_identity', 'theme_collection', 'theme_navigation', 'extension_state', 'extension_catalog',
    ];
    private const int MAX_ROWS = 12000;
    private const int BATCH = 64;
    private const array REVISIONED = ['theme_identity', 'theme_collection', 'theme_navigation', 'extension_catalog'];

    public function __construct(
        private DatabaseConfigFile $configuration,
        private SetupAuthorization $setup,
        private string $project,
    ) {
    }

    /** @param array<string, string> $repair */
    public function capture(array $repair = []): string
    {
        $config = $this->configuration->resolve();
        $connection = DatabaseConnection::open($config);
        try {
            $connection->setTransactionIsolation(TransactionIsolationLevel::REPEATABLE_READ);

            return $connection->transactional(function (Connection $database) use ($config, $repair): string {
                $tables = [];
                $budget = BackupVault::LIMIT - 2048;
                $totalRows = 0;
                foreach (self::TABLES as $suffix) {
                    $name = $config->table($suffix);
                    $this->requireTransactionalTable($database, $name);
                    $order = match ($suffix) {
                        'content_trash' => 'translation_id',
                        'content_revision_seo' => 'revision_id',
                        'content_revision_blocks' => 'revision_id, block_order',
                        'content_revision_terms' => 'revision_id, term_id',
                        'extension_state' => 'extension_id',
                        default => 'id',
                    };
                    $rows = [];
                    for ($offset = 0;; $offset += self::BATCH) {
                        $chunk = $database->fetchAllAssociative(
                            "SELECT * FROM $name ORDER BY $order LIMIT " . self::BATCH . ' OFFSET ' . $offset,
                        );
                        foreach ($chunk as $row) {
                            $budget -= strlen(json_encode($row, JSON_THROW_ON_ERROR)) + 1;
                            if (++$totalRows > self::MAX_ROWS || $budget < 0) {
                                throw new InvalidArgumentException('Site exceeds the supported snapshot size.');
                            }
                            $rows[] = $row;
                        }
                        if (count($chunk) < self::BATCH) {
                            break;
                        }
                    }
                    $tables[$suffix] = $rows;
                }
                $media = [];
                foreach ($tables['media_assets'] as $entry) {
                    $id = $entry['public_id'];
                    if (!is_string($id) || !Uuid::isValid($id, Uuid::FORMAT_RFC_4122)) {
                        throw new RuntimeException('Invalid recorded media ID.');
                    }
                    $path = $this->mediaPath($id);
                    $bytes = realpath($path) === $path
                        ? file_get_contents($path, length: MediaLibrary::MAX_BYTES + 1) : false;
                    if ($bytes === false && isset($repair[$id])) {
                        $bytes = $repair[$id];
                    }
                    if (!$this->matchingMedia($bytes, $entry)) {
                        throw new InvalidArgumentException('A referenced media file is missing or damaged.');
                    }
                    $encoded = base64_encode($bytes);
                    $budget -= strlen($encoded) + strlen($id) + 8;
                    if ($budget < 0) {
                        throw new InvalidArgumentException('Site exceeds the supported snapshot size.');
                    }
                    $media[$id] = $encoded;
                }

                return json_encode([
                    'schema' => 1,
                    'installation' => $this->installation(),
                    'version' => $this->version($database, $config),
                    'tables' => $tables,
                    'media' => $media,
                ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES);
            });
        } finally {
            $connection->close();
        }
    }

    /** @return Snapshot */
    public function inspect(string $json): array
    {
        $config = $this->configuration->resolve();
        $connection = DatabaseConnection::open($config);
        try {
            return $this->validate($json, $connection, $config);
        } finally {
            $connection->close();
        }
    }

    public function retarget(string $plain): string
    {
        $data = json_decode($plain, true, depth: 8, flags: JSON_THROW_ON_ERROR);
        if (
            !is_array($data) || !is_string($original = $data['installation'] ?? null)
            || preg_match('/\A[a-f0-9]{64}\z/', $original) !== 1
        ) {
            throw new InvalidArgumentException('Backup installation identity is invalid.');
        }
        $data['installation'] = $this->installation();
        $portable = json_encode($data, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES);
        $this->inspect($portable);

        return $portable;
    }

    public function restore(string $json, string $actor): void
    {
        $config = $this->configuration->resolve();
        $connection = DatabaseConnection::open($config);
        try {
            $snapshot = $this->validate($json, $connection, $config);
            // Media IDs are immutable. Adding verified missing files is safe before committing a new database view.
            $this->stageMedia($snapshot['media']);
            $connection->transactional(static function (Connection $transaction) use (
                $config,
                $snapshot,
                $actor,
            ): void {
                $revisions = [];
                foreach (self::REVISIONED as $suffix) {
                    $table = $config->table($suffix);
                    $current = $transaction->fetchOne("SELECT revision FROM $table WHERE id = 1 FOR UPDATE");
                    if (!is_numeric($current)) {
                        throw new RuntimeException('Current settings revision is unavailable.');
                    }
                    $revisions[$suffix] = (int) $current;
                }
                foreach (array_reverse(self::TABLES) as $suffix) {
                    $transaction->executeStatement('DELETE FROM ' . $config->table($suffix));
                }
                foreach ($snapshot['tables'] as $suffix => $rows) {
                    $table = $config->table($suffix);
                    foreach ($rows as $row) {
                        if (isset($revisions[$suffix])) {
                            if (!is_numeric($revision = $row['revision'] ?? null)) {
                                throw new RuntimeException('Backup settings revision is invalid.');
                            }
                            $row['revision'] = max($revisions[$suffix], (int) $revision) + 1;
                        }
                        $transaction->insert($table, $row);
                    }
                    $actual = $transaction->fetchOne("SELECT COUNT(*) FROM $table");
                    if (!is_numeric($actual) || (int) $actual !== count($rows)) {
                        throw new RuntimeException('Restored database count verification failed.');
                    }
                }
                AuditLog::record($transaction, $config, AuditLog::SITE_RESTORED, $actor, 'native-site');
            });
        } finally {
            $connection->close();
        }
    }

    /** @return Snapshot */
    private function validate(string $json, Connection $connection, DatabaseConfig $config): array
    {
        $data = json_decode($json, true, depth: 8, flags: JSON_THROW_ON_ERROR);
        if (
            !is_array($data) || count($data) !== 5 || ($data['schema'] ?? null) !== 1
            || ($data['installation'] ?? null) !== $this->installation()
            || ($data['version'] ?? null) !== $this->version($connection, $config)
            || !is_array($tables = $data['tables'] ?? null) || array_keys($tables) !== self::TABLES
            || !is_array($files = $data['media'] ?? null)
        ) {
            throw new InvalidArgumentException('Backup installation or database structure is incompatible.');
        }
        $validated = [];
        $totalRows = 0;
        foreach (self::TABLES as $suffix) {
            $table = $config->table($suffix);
            $this->requireTransactionalTable($connection, $table);
            $columns = $connection->fetchFirstColumn(
                'SELECT COLUMN_NAME FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ?'
                    . ' ORDER BY ORDINAL_POSITION',
                [$table],
            );
            if ($columns === [] || !is_array($rows = $tables[$suffix]) || !array_is_list($rows)) {
                throw new InvalidArgumentException('Invalid database backup record.');
            }
            $totalRows += count($rows);
            if ($totalRows > self::MAX_ROWS) {
                throw new InvalidArgumentException('Backup row limit exceeded.');
            }
            $validated[$suffix] = [];
            foreach ($rows as $row) {
                if (!is_array($row) || array_keys($row) !== $columns) {
                    throw new InvalidArgumentException('Backup columns do not match the installation.');
                }
                $safe = [];
                foreach ($row as $name => $value) {
                    if (
                        !is_string($name) || preg_match('/\A[a-z][a-z0-9_]*\z/', $name) !== 1
                        || !(is_int($value) || is_string($value) || $value === null)
                    ) {
                        throw new InvalidArgumentException('Invalid backup field.');
                    }
                    $safe[$name] = $value;
                }
                $validated[$suffix][] = $safe;
            }
        }

        $this->checkNativeReferences($validated);
        $media = [];
        foreach ($validated['media_assets'] as $entry) {
            $id = $entry['public_id'];
            if (!is_string($id) || !Uuid::isValid($id, Uuid::FORMAT_RFC_4122) || isset($media[$id])) {
                throw new InvalidArgumentException('Invalid backup media reference.');
            }
            $encoded = $files[$id] ?? null;
            $bytes = is_string($encoded) ? base64_decode($encoded, true) : false;
            if (!$this->matchingMedia($bytes, $entry)) {
                throw new InvalidArgumentException('Backup media failed its digest or format check.');
            }
            $media[$id] = $bytes;
        }
        if (count($media) !== count($files)) {
            throw new InvalidArgumentException('Backup contains unreferenced media.');
        }

        return ['tables' => $validated, 'media' => $media];
    }

    /** @param Rows $tables */
    private function checkNativeReferences(array $tables): void
    {
        foreach (self::REVISIONED as $table) {
            $rows = $tables[$table];
            if (count($rows) !== 1 || $this->identity($rows[0]['id'] ?? null) !== '1') {
                throw new InvalidArgumentException('Backup site settings are incomplete.');
            }
        }
        $appearance = $tables['theme_identity'][0]['settings'] ?? null;
        if (!is_string($appearance)) {
            throw new InvalidArgumentException('Backup site appearance is invalid.');
        }
        $settings = json_decode($appearance, true, depth: 4, flags: JSON_THROW_ON_ERROR);
        if ($settings !== []) {
            SiteAppearance::parse($settings);
        }

        $revisions = [];
        foreach ($tables['content_revisions'] as $row) {
            $id = 'revision-' . $this->identity($row['id']);
            if (isset($revisions[$id])) {
                throw new InvalidArgumentException('Backup contains duplicate content revisions.');
            }
            $revisions[$id] = $this->identity($row['translation_id']);
        }
        foreach ($tables['content_translations'] as $row) {
            $translation = $this->identity($row['id']);
            foreach (['draft_revision_id', 'published_revision_id'] as $reference) {
                if ($row[$reference] !== null) {
                    $revision = 'revision-' . $this->identity($row[$reference]);
                    if (($revisions[$revision] ?? null) !== $translation) {
                        throw new InvalidArgumentException('Backup contains an invalid publication reference.');
                    }
                }
            }
        }
    }

    private function identity(int|string|null $value): string
    {
        if ($value === null || preg_match('/\A[1-9][0-9]{0,19}\z/', (string) $value) !== 1) {
            throw new InvalidArgumentException('Invalid native record identity.');
        }

        return (string) $value;
    }

    /**
     * @param array<string, mixed> $entry
     * @phpstan-assert-if-true string $bytes
     */
    private function matchingMedia(string|false $bytes, array $entry): bool
    {
        if (
            !is_string($bytes) || strlen($bytes) > MediaLibrary::MAX_BYTES
            || !is_numeric($entry['byte_size']) || strlen($bytes) !== (int) $entry['byte_size']
            || !is_numeric($entry['width']) || !is_numeric($entry['height'])
        ) {
            return false;
        }
        $mime = $entry['mime'];
        $image = @getimagesizefromstring($bytes);

        return in_array($mime, ['image/jpeg', 'image/png', 'image/webp'], true)
            && $image !== false && $image['mime'] === $mime
            && $image[0] === (int) $entry['width'] && $image[1] === (int) $entry['height']
            && is_string($entry['checksum']) && hash_equals($entry['checksum'], hash('sha256', $bytes));
    }

    /** @param array<string, string> $files */
    private function stageMedia(array $files): void
    {
        $directory = $this->project . '/var/media';
        $filesystem = new Filesystem();
        $filesystem->mkdir($directory, 0700);
        if (realpath($directory) !== $directory || (fileperms($directory) & 0777) !== 0700) {
            throw new RuntimeException('Media storage is unavailable.');
        }
        $missing = [];
        foreach ($files as $id => $bytes) {
            $path = $this->mediaPath($id);
            if (!file_exists($path) && !is_link($path)) {
                $missing[$path] = $bytes;
            } elseif (
                realpath($path) !== $path || !is_file($path) || hash_file('sha256', $path) !== hash('sha256', $bytes)
            ) {
                throw new InvalidArgumentException('Existing media conflicts with this backup.');
            }
        }
        $mask = umask(0077);
        try {
            foreach ($missing as $path => $bytes) {
                $filesystem->dumpFile($path, $bytes);
            }
        } finally {
            umask($mask);
        }
    }

    private function mediaPath(string $id): string
    {
        return $this->project . '/var/media/' . $id . '.bin';
    }

    private function installation(): string
    {
        return $this->setup->installedAttempt() ?? throw new RuntimeException('Installation is not ready.');
    }

    private function version(Connection $connection, DatabaseConfig $config): string
    {
        $ledger = $config->table('schema_migrations');

        return hash('sha256', json_encode(
            $connection->fetchFirstColumn("SELECT version FROM $ledger ORDER BY version"),
            JSON_THROW_ON_ERROR,
        ));
    }

    private function requireTransactionalTable(Connection $connection, string $table): void
    {
        $engine = $connection->fetchOne(
            'SELECT ENGINE FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ?',
            [$table],
        );
        if (!is_string($engine) || strcasecmp($engine, 'InnoDB') !== 0) {
            throw new InvalidArgumentException('Backup requires transactional native tables.');
        }
    }
}
