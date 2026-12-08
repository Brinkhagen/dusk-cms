<?php

declare(strict_types=1);

namespace Dusk\Media\Infrastructure;

use Closure;
use Doctrine\DBAL\Connection;
use Dusk\Shared\Infrastructure\Database\DatabaseConfig;
use Dusk\Shared\Infrastructure\Database\DatabaseConfigFile;
use Dusk\Shared\Infrastructure\Database\DatabaseConnection;
use finfo;
use InvalidArgumentException;
use RuntimeException;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\Uid\Uuid;
use Throwable;

final readonly class MediaLibrary
{
    public const int MAX_BYTES = 2_097_152;
    private const array TYPES = ['image/jpeg', 'image/png', 'image/webp'];
    private string $directory;

    public function __construct(string $project, private DatabaseConfigFile $configuration)
    {
        $this->directory = $project . '/var/media';
    }

    public function upload(UploadedFile $upload, string $alt, string $actor): string
    {
        $file = $upload->getPathname();
        $alt = trim($alt);
        $size = $upload->isValid() ? $upload->getSize() : false;
        if (
            $size === false || $size < 1 || $size > self::MAX_BYTES
            || !mb_check_encoding($alt, 'UTF-8') || mb_strlen($alt, 'UTF-8') > 200
        ) {
            throw new InvalidArgumentException('Invalid image upload.');
        }
        $data = file_get_contents($file, length: self::MAX_BYTES + 1);
        if ($data === false || strlen($data) !== $size) {
            throw new RuntimeException('The image could not be read.');
        }

        $image = $this->describe($data, $alt);
        $config = $this->configuration->resolve();
        $connection = DatabaseConnection::open($config);
        $files = [];
        try {
            $id = $this->store($connection, $config, $actor, $data, $image, $files);
        } catch (Throwable $failure) {
            $this->cleanUnreferenced($connection, $config, $files);
            throw $failure;
        } finally {
            $connection->close();
        }

        return $id;
    }

    /** @return list<array<string, mixed>> */
    public function list(string $before): array
    {
        $config = $this->configuration->resolve();
        $assets = $config->table('media_assets');

        return DatabaseConnection::open($config)->fetchAllAssociative(
            "SELECT public_id id, width, height, alt FROM $assets
             WHERE public_id < ? ORDER BY public_id DESC LIMIT 51",
            [$before === '' ? '~' : $before],
        );
    }

    /** @return array{id: string, alt: string, sha256: string, bytes: string}|null */
    public function portableImage(string $id): ?array
    {
        $config = $this->configuration->resolve();
        $table = $config->table('media_assets');
        $asset = DatabaseConnection::open($config)->fetchAssociative(
            "SELECT mime, checksum, alt FROM $table WHERE public_id = ?",
            [$id],
        );
        if ($asset === false || !is_string($asset['checksum']) || !is_string($asset['alt'])) {
            return null;
        }
        $file = $this->locate($id, $asset['mime']);
        if ($file === null) {
            return null;
        }
        $bytes = file_get_contents($file['path'], length: self::MAX_BYTES + 1);
        if (
            !is_string($bytes) || strlen($bytes) > self::MAX_BYTES
            || !hash_equals($asset['checksum'], hash('sha256', $bytes))
        ) {
            return null;
        }

        return ['id' => $id, 'alt' => $asset['alt'], 'sha256' => $asset['checksum'], 'bytes' => $bytes];
    }

    /**
     * @template T
     * @param array<string, array{alt: string, bytes: string}> $images
     * @param Closure(Connection, array<string, string>): T $complete
     * @return T
     */
    public function importWith(array $images, string $actor, Closure $complete): mixed
    {
        $descriptions = [];
        foreach ($images as $source => $image) {
            $descriptions[$source] = $this->describe($image['bytes'], $image['alt']);
        }
        $config = $this->configuration->resolve();
        $connection = DatabaseConnection::open($config);
        try {
            $this->ensureDirectory();
            $destination = [];
            foreach ($images as $source => $image) {
                $destination[$source] = Uuid::v7()->toRfc4122();
            }
            $journal = new MediaImportJournal($this->directory);

            return $journal->record(
                $connection,
                $config->table('media_assets'),
                $destination,
                function () use ($connection, $actor, $complete, $config, $descriptions, $destination, $images): mixed {
                    return $connection->transactional(function (Connection $transaction) use (
                        $actor,
                        $complete,
                        $config,
                        $descriptions,
                        $destination,
                        $images,
                    ): mixed {
                        $files = [];
                        foreach ($images as $source => $image) {
                            $this->store(
                                $transaction,
                                $config,
                                $actor,
                                $image['bytes'],
                                $descriptions[$source],
                                $files,
                                $destination[$source],
                            );
                        }

                        return $complete($transaction, $destination);
                    });
                },
            );
        } finally {
            $connection->close();
        }
    }

    /** @return array{mime: string, width: int, height: int, alt: string} */
    private function describe(string $data, string $alt): array
    {
        if (
            $data === '' || strlen($data) > self::MAX_BYTES
            || !mb_check_encoding($alt, 'UTF-8') || mb_strlen($alt, 'UTF-8') > 200
        ) {
            throw new InvalidArgumentException('Invalid image upload.');
        }
        $mime = new finfo(FILEINFO_MIME_TYPE)->buffer($data);
        $image = @getimagesizefromstring($data);
        if (
            !in_array($mime, self::TYPES, true) || $image === false || $image['mime'] !== $mime
            || $image[0] < 1 || $image[1] < 1 || $image[0] > 8192 || $image[1] > 8192
            || $image[0] * $image[1] > 20_000_000
        ) {
            throw new InvalidArgumentException('Unsupported image.');
        }

        return ['mime' => $mime, 'width' => $image[0], 'height' => $image[1], 'alt' => trim($alt)];
    }

    /**
     * @param array{mime: string, width: int, height: int, alt: string} $image
     * @param array<string, string> $files
     */
    private function store(
        Connection $database,
        DatabaseConfig $config,
        string $actor,
        string $data,
        array $image,
        array &$files,
        ?string $reservedId = null,
    ): string {
        $this->ensureDirectory();
        $id = $reservedId ?? Uuid::v7()->toRfc4122();
        $path = $this->path($id);
        $this->write($path, $data);
        $files[$id] = $path;
        $assets = $config->table('media_assets');
        $database->executeStatement(
            "INSERT INTO $assets (public_id, actor, mime, checksum, byte_size, width, height, alt, created_at)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, UTC_TIMESTAMP(6))",
            [
                $id, $actor, $image['mime'], hash('sha256', $data), strlen($data),
                $image['width'], $image['height'], $image['alt'],
            ],
        );

        return $id;
    }

    /** @param array<string, string> $files */
    private function cleanUnreferenced(Connection $database, DatabaseConfig $config, array $files): void
    {
        $table = $config->table('media_assets');
        try {
            foreach ($files as $id => $path) {
                if ($database->fetchOne("SELECT 1 FROM $table WHERE public_id = ?", [$id]) === false) {
                    @unlink($path);
                }
            }
        } catch (Throwable) {
            // Retain private files if commit delivery or the database outcome cannot be confirmed.
        }
    }

    /** @return array{path: string, mime: string}|null */
    public function image(string $id): ?array
    {
        $config = $this->configuration->resolve();
        $assets = $config->table('media_assets');
        $mime = DatabaseConnection::open($config)->fetchOne("SELECT mime FROM $assets WHERE public_id = ?", [$id]);
        return $this->locate($id, $mime);
    }

    /** @return array{path: string, mime: string}|null */
    public function publishedImage(string $id): ?array
    {
        $config = $this->configuration->resolve();
        $assets = $config->table('media_assets');
        $blocks = $config->table('content_revision_blocks');
        $translations = $config->table('content_translations');
        $trash = $config->table('content_trash');
        $mime = DatabaseConnection::open($config)->fetchOne(
            "SELECT a.mime FROM $assets a JOIN $blocks b ON b.asset_id = a.id
             JOIN $translations t ON t.published_revision_id = b.revision_id
             LEFT JOIN $trash x ON x.translation_id = t.id
             WHERE a.public_id = ? AND b.kind = 'image' AND x.translation_id IS NULL LIMIT 1",
            [$id],
        );

        return $this->locate($id, $mime);
    }

    /** @return array{path: string, mime: string}|null */
    private function locate(string $id, mixed $mime): ?array
    {
        if (!is_string($mime) || !in_array($mime, self::TYPES, true)) {
            return null;
        }
        $path = $this->path($id);
        if (realpath($path) !== $path || !is_readable($path) || !is_file($path)) {
            return null;
        }

        return ['path' => $path, 'mime' => $mime];
    }

    private function ensureDirectory(): void
    {
        if (
            realpath(dirname($this->directory)) !== dirname($this->directory)
            || (!is_dir($this->directory) && !@mkdir($this->directory, 0700) && !is_dir($this->directory))
            || realpath($this->directory) !== $this->directory
            || ((int) fileperms($this->directory) & 0777) !== 0700
        ) {
            throw new RuntimeException('Private image storage is unavailable.');
        }
    }

    private function path(string $id): string
    {
        if (!Uuid::isValid($id, Uuid::FORMAT_RFC_4122)) {
            throw new InvalidArgumentException('Invalid image ID.');
        }

        return $this->directory . '/' . $id . '.bin';
    }

    private function write(string $path, string $data): void
    {
        $mask = umask(0077);
        try {
            $handle = @fopen($path, 'xb');
        } finally {
            umask($mask);
        }
        if ($handle === false) {
            throw new RuntimeException('Private image storage is unavailable.');
        }
        $ready = false;
        try {
            $ready = fwrite($handle, $data) === strlen($data) && fflush($handle) && fsync($handle);
        } finally {
            fclose($handle);
            if (!$ready) {
                @unlink($path);
            }
        }
        if (!$ready) {
            throw new RuntimeException('Private image storage could not be written.');
        }
    }
}
