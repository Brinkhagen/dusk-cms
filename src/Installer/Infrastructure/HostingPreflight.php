<?php

declare(strict_types=1);

namespace Dusk\Installer\Infrastructure;

use Dusk\Shared\Infrastructure\Platform\RuntimeRequirements;
use FilesystemIterator;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use SplFileInfo;
use Symfony\Component\HttpFoundation\Request;
use UnexpectedValueException;

final readonly class HostingPreflight
{
    public function __construct(private string $projectDirectory)
    {
    }

    /**
     * @return list<'https_required'|'invalid_document_root'|'unsafe_private_storage'
     *     |'writable_code'|'unsafe_code'|'unsupported_runtime'>
     */
    public function failures(Request $request, string $storageDirectory): array
    {
        $failures = [];
        if (RuntimeRequirements::current() !== []) {
            $failures[] = 'unsupported_runtime';
        }
        if (!$request->isSecure()) {
            $failures[] = 'https_required';
        }

        $expectedRoot = realpath($this->projectDirectory . '/public');
        $configuredRoot = $request->server->getString('DOCUMENT_ROOT');
        $documentRoot = $configuredRoot === '' ? false : realpath($configuredRoot);
        if (
            $expectedRoot === false || $expectedRoot !== $documentRoot
            || !is_dir($expectedRoot) || is_link($this->projectDirectory . '/public')
        ) {
            $failures[] = 'invalid_document_root';
        }

        $storage = realpath($storageDirectory);
        if (
            $storage === false
            || $expectedRoot === false
            || $storage === $expectedRoot
            || str_starts_with($storage, $expectedRoot . DIRECTORY_SEPARATOR)
            || $storage !== $storageDirectory
            || !is_dir($storage)
            || !is_writable($storage)
            || ((int) fileperms($storage) & 0777) !== 0700
        ) {
            $failures[] = 'unsafe_private_storage';
        }

        $codeFailure = $this->codeFailure();
        if ($codeFailure !== null) {
            $failures[] = $codeFailure;
        }

        if ($failures === [] && !$this->canWritePrivateFiles($storageDirectory)) {
            $failures[] = 'unsafe_private_storage';
        }

        return $failures;
    }

    private function canWritePrivateFiles(string $directory): bool
    {
        $path = $directory . '/.preflight-' . bin2hex(random_bytes(16));
        $link = $path . '.link';
        $renamed = $path . '.renamed';
        $mask = umask(0077);
        try {
            $file = @fopen($path, 'x+b');
        } finally {
            umask($mask);
        }
        if ($file === false) {
            return false;
        }

        $competingHandle = false;
        try {
            $competingHandle = @fopen($path, 'r+b');
            $wouldBlock = 0;
            $stat = fstat($file);
            $verified = $stat !== false && ($stat['mode'] & 0177777) === 0100600
                && fwrite($file, 'ok') === 2 && fflush($file) && fsync($file)
                && flock($file, LOCK_EX | LOCK_NB) && $competingHandle !== false
                && !flock($competingHandle, LOCK_EX | LOCK_NB, $wouldBlock) && $wouldBlock === 1
                && @link($path, $link) && @rename($link, $renamed)
                && @file_get_contents($renamed) === 'ok';
        } finally {
            if ($competingHandle !== false) {
                fclose($competingHandle);
            }
            fclose($file);
            $clean = @unlink($path);
            foreach ([$link, $renamed] as $entry) {
                if (is_file($entry) && !@unlink($entry)) {
                    $clean = false;
                }
            }
        }

        return $verified && $clean;
    }

    /** @return 'writable_code'|'unsafe_code'|null */
    private function codeFailure(): ?string
    {
        if (is_writable($this->projectDirectory)) {
            return 'writable_code';
        }

        foreach (['bin', 'config', 'migrations', 'public', 'src', 'vendor'] as $directory) {
            $path = $this->projectDirectory . '/' . $directory;
            if (is_link($path) || !is_dir($path) || !is_readable($path)) {
                return 'unsafe_code';
            }
            if (is_writable($path)) {
                return 'writable_code';
            }

            try {
                $entries = new RecursiveIteratorIterator(
                    new RecursiveDirectoryIterator($path, FilesystemIterator::SKIP_DOTS),
                    RecursiveIteratorIterator::SELF_FIRST,
                );
                foreach ($entries as $entry) {
                    if (
                        !$entry instanceof SplFileInfo || $entry->isLink() || !$entry->isReadable()
                        || (!$entry->isDir() && !$entry->isFile())
                    ) {
                        return 'unsafe_code';
                    }
                    if ($entry->isWritable()) {
                        return 'writable_code';
                    }
                }
            } catch (UnexpectedValueException) {
                return 'unsafe_code';
            }
        }

        return null;
    }
}
