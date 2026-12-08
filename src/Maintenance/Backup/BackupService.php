<?php

declare(strict_types=1);

namespace Dusk\Maintenance\Backup;

use Throwable;

final readonly class BackupService
{
    public function __construct(private BackupVault $vault, private SiteSnapshot $site)
    {
    }

    public function create(): string
    {
        $plain = $this->site->capture();
        $id = $this->saveVerified($plain, recovery: false);
        $this->vault->trim($id, $this->vault->settings());

        return $id;
    }

    /** @return array{records: int, files: int} */
    public function verify(string $id): array
    {
        $data = $this->site->inspect($this->vault->open($this->vault->bytes($id)));

        return [
            'records' => array_sum(array_map('count', $data['tables'])),
            'files' => count($data['media']),
        ];
    }

    public function import(string $bytes): string
    {
        $plain = $this->vault->open($bytes);
        $this->site->inspect($plain);
        $id = $this->saveVerified($plain, recovery: false);
        $this->vault->trim($id, $this->vault->settings());

        return $id;
    }

    public function recover(string $archive, #[\SensitiveParameter] string $key): string
    {
        $plain = $this->site->retarget(BackupVault::openWithKey($archive, $key));
        $id = $this->saveVerified($plain, recovery: false);
        $this->vault->trim($id, $this->vault->settings());

        return $id;
    }

    public function restore(string $id, string $actor): string
    {
        $plain = $this->vault->open($this->vault->bytes($id));
        $target = $this->site->inspect($plain);
        $recovery = $this->saveVerified($this->site->capture($target['media']), recovery: true);
        $this->vault->trim($recovery, 2, recovery: true);
        $this->site->restore($plain, $actor);

        return $recovery;
    }

    private function saveVerified(string $plain, bool $recovery): string
    {
        $id = $this->vault->write($plain, $recovery);
        try {
            $this->verify($id);
        } catch (Throwable $failure) {
            $this->vault->delete($id);
            throw $failure;
        }

        return $id;
    }
}
