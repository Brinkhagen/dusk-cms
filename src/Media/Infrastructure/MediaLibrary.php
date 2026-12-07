<?php

declare(strict_types=1);

namespace Dusk\Media\Infrastructure;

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
        $mime = new finfo(FILEINFO_MIME_TYPE)->file($file);
        $image = @getimagesize($file);
        if (
            !in_array($mime, self::TYPES, true) || $image === false || $image['mime'] !== $mime
            || $image[0] < 1 || $image[1] < 1 || $image[0] > 8192 || $image[1] > 8192
            || $image[0] * $image[1] > 20_000_000
        ) {
            throw new InvalidArgumentException('Unsupported image.');
        }
        $this->ensureDirectory();
        $id = Uuid::v7()->toRfc4122();
        $path = $this->path($id);
        $data = file_get_contents($file, length: self::MAX_BYTES + 1);
        if ($data === false || strlen($data) !== $size) {
            throw new RuntimeException('The image could not be read.');
        }
        $this->write($path, $data);
        try {
            $config = $this->configuration->resolve();
            $assets = $config->table('media_assets');
            DatabaseConnection::open($config)->executeStatement(
                "INSERT INTO $assets (public_id, actor, mime, checksum, byte_size, width, height, alt, created_at)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, UTC_TIMESTAMP(6))",
                [$id, $actor, $mime, hash('sha256', $data), $size, $image[0], $image[1], $alt],
            );
        } catch (Throwable $failure) {
            @unlink($path);
            throw $failure;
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
