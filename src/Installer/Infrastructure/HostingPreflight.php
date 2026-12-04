<?php

declare(strict_types=1);

namespace Dusk\Installer\Infrastructure;

use Symfony\Component\HttpFoundation\Request;

final readonly class HostingPreflight
{
    public function __construct(private string $projectDirectory)
    {
    }

    /**
     * @return list<'https_required'|'invalid_document_root'|'unsafe_private_storage'|'writable_code'>
     */
    public function failures(Request $request, string $storageDirectory): array
    {
        $failures = [];
        if (!$request->isSecure()) {
            $failures[] = 'https_required';
        }

        $expectedRoot = realpath($this->projectDirectory . '/public');
        $configuredRoot = $request->server->getString('DOCUMENT_ROOT');
        $documentRoot = $configuredRoot === '' ? false : realpath($configuredRoot);
        if ($expectedRoot === false || $expectedRoot !== $documentRoot || !is_dir($expectedRoot)) {
            $failures[] = 'invalid_document_root';
        }

        $storage = realpath($storageDirectory);
        if (
            $storage === false
            || $expectedRoot === false
            || $storage === $expectedRoot
            || str_starts_with($storage, $expectedRoot . DIRECTORY_SEPARATOR)
            || is_link($storageDirectory)
            || !is_dir($storage)
            || !is_writable($storage)
        ) {
            $failures[] = 'unsafe_private_storage';
        }

        if (
            $expectedRoot !== false && (
            is_writable($expectedRoot) || is_writable($expectedRoot . '/index.php')
            || is_writable($this->projectDirectory . '/src') || is_writable($this->projectDirectory . '/vendor')
            || is_writable($this->projectDirectory . '/config') || is_writable($this->projectDirectory)
            )
        ) {
            $failures[] = 'writable_code';
        }

        return $failures;
    }
}
