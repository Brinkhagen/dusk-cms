<?php

declare(strict_types=1);

namespace Dusk\Media\Infrastructure;

use Closure;
use Doctrine\DBAL\Connection;
use FilesystemIterator;
use RuntimeException;
use SplFileInfo;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\Uid\Uuid;
use Throwable;

final readonly class MediaImportJournal
{
    private string $folder;

    public function __construct(private string $media)
    {
        $this->folder = $media . '/pending';
    }

    /**
     * @template T
     * @param array<string, string> $destination
     * @param Closure(): T $write
     * @return T
     */
    public function record(Connection $database, string $table, array $destination, Closure $write): mixed
    {
        $this->prepare();
        $this->reconcile($database, $table);
        $path = $this->folder . '/' . bin2hex(random_bytes(16)) . '.json';
        new Filesystem()->dumpFile($path, json_encode(array_values($destination), JSON_THROW_ON_ERROR));
        if (!chmod($path, 0600)) {
            throw new RuntimeException('Could not protect import recovery state.');
        }
        $handle = fopen($path, 'r+b');
        if ($handle === false) {
            throw new RuntimeException('Could not open import recovery state.');
        }
        try {
            if (!flock($handle, LOCK_EX | LOCK_NB)) {
                throw new RuntimeException('Could not lock import recovery state.');
            }

            try {
                return $write();
            } finally {
                $this->finish($database, $table, $path, array_values($destination));
            }
        } finally {
            fclose($handle);
        }
    }

    private function prepare(): void
    {
        new Filesystem()->mkdir($this->folder, 0700);
        if (realpath($this->folder) !== $this->folder || (fileperms($this->folder) & 0777) !== 0700) {
            throw new RuntimeException('Private import recovery storage is unavailable.');
        }
    }

    private function reconcile(Connection $database, string $table): void
    {
        $cutoff = time() - 60;
        $processed = 0;
        foreach (new FilesystemIterator($this->folder, FilesystemIterator::SKIP_DOTS) as $record) {
            if (
                !$record instanceof SplFileInfo || $record->isLink() || !$record->isFile()
                || preg_match('/\A[a-f0-9]{32}\.json\z/', $record->getFilename()) !== 1
                || $record->getMTime() > $cutoff
            ) {
                continue;
            }
            if (++$processed > 16) {
                break;
            }
            $path = $record->getPathname();
            $handle = @fopen($path, 'r+b');
            if ($handle === false) {
                continue;
            }
            try {
                if (flock($handle, LOCK_EX | LOCK_NB) && realpath($path) === $path) {
                    $raw = stream_get_contents($handle, 1025);
                    $ids = is_string($raw) ? json_decode($raw, true) : null;
                    if (is_array($ids) && array_is_list($ids) && count($ids) <= 16) {
                        $verified = [];
                        foreach ($ids as $id) {
                            if (is_string($id) && Uuid::isValid($id, Uuid::FORMAT_RFC_4122)) {
                                $verified[] = $id;
                            }
                        }
                        if (count($verified) === count($ids)) {
                            $this->finish($database, $table, $path, $verified);
                        }
                    }
                }
            } finally {
                fclose($handle);
            }
        }
    }

    /** @param list<string> $ids */
    private function finish(Connection $database, string $table, string $journal, array $ids): void
    {
        try {
            foreach ($ids as $id) {
                if ($database->fetchOne("SELECT 1 FROM $table WHERE public_id = ?", [$id]) !== false) {
                    continue;
                }
                $file = $this->media . '/' . $id . '.bin';
                if (realpath($file) === $file && !unlink($file)) {
                    return;
                }
            }
            @unlink($journal);
        } catch (Throwable) {
            // The next import can retry when a database outcome or filesystem write is uncertain.
        }
    }
}
