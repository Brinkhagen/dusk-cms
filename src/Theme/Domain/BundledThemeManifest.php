<?php

declare(strict_types=1);

namespace Dusk\Theme\Domain;

use InvalidArgumentException;
use JsonException;

final readonly class BundledThemeManifest
{
    /** @param array<string, string> $templates */
    private function __construct(
        public string $id,
        public string $stylesheet,
        private array $templates,
    ) {
    }

    public static function fromJson(string $source): self
    {
        if (strlen($source) > 4096) {
            throw new InvalidArgumentException('Theme manifest exceeds its size limit.');
        }

        try {
            $data = json_decode($source, true, 8, JSON_THROW_ON_ERROR);
        } catch (JsonException $error) {
            throw new InvalidArgumentException('Invalid theme manifest.', previous: $error);
        }

        if (
            !is_array($data) || count($data) !== 4 || ($data['api'] ?? null) !== 1
            || !is_string($data['id'] ?? null)
            || preg_match('/\A[a-z][a-z0-9-]{0,30}\.[a-z][a-z0-9-]{0,30}\z/D', $data['id']) !== 1
            || !is_string($data['stylesheet'] ?? null)
            || preg_match('~\A/styles/[a-z][a-z0-9-]{0,47}\.css\z~D', $data['stylesheet']) !== 1
            || !is_array($data['views'] ?? null) || count($data['views']) !== count(ThemeView::cases())
        ) {
            throw new InvalidArgumentException('Unsupported theme manifest.');
        }

        $templates = [];
        foreach (ThemeView::cases() as $view) {
            $file = $data['views'][$view->value] ?? null;
            if (!is_string($file) || preg_match('/\A[a-z][a-z0-9-]{0,47}\.html\.twig\z/D', $file) !== 1) {
                throw new InvalidArgumentException('Unsupported theme template.');
            }
            $templates[$view->value] = $file;
        }

        return new self($data['id'], $data['stylesheet'], $templates);
    }

    public function template(ThemeView $view): string
    {
        return $this->templates[$view->value];
    }
}
