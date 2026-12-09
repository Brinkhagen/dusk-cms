<?php

declare(strict_types=1);

use Dusk\Content\Domain\ContentBlocks;
use Dusk\Content\Domain\ContentKind;
use Dusk\Content\Domain\ContentLanguage;
use Dusk\Content\Domain\PageDraft;
use Dusk\Content\Domain\PostTerms;
use Dusk\Content\Domain\SeoFields;
use Dusk\Media\Infrastructure\MediaLibrary;
use Dusk\Theme\Domain\StandardTheme;
use Symfony\Component\Uid\Uuid;

/** A reviewed fixture shared by the demo provisioner and the optional native-transfer download. */
final readonly class SampleSite
{
    /** @param list<array{
     *     kind: ContentKind, menu: bool, translations: array<string, array{
     *         draft: PageDraft, terms: ?PostTerms, blocks: ContentBlocks, seo: SeoFields
     *     }>
     * }> $documents
     * @param array<string, array{alt: string, bytes: string}> $media
     */
    private function __construct(
        public StandardTheme $theme,
        public string $name,
        public string $logo,
        public array $documents,
        public array $media,
    ) {
    }

    public static function load(string $key): self
    {
        $theme = in_array($key, ['forma', 'dusk'], true)
            ? StandardTheme::Default : StandardTheme::tryFrom('brinkhagen.' . $key);
        if ($theme === null) {
            throw new InvalidArgumentException('Unknown sample.');
        }
        $directory = __DIR__ . '/content/' . $key;
        $manifest = json_decode(self::read($directory . '/site.json', 524288), true, depth: 8, flags: JSON_THROW_ON_ERROR);
        $namespace = Uuid::fromString('a688a13b-fb43-503d-8ca6-b147bea4d577');
        $logo = Uuid::v5($namespace, "$key:site-logo")->toRfc4122();
        $media = [$logo => ['bytes' => self::read($directory . '/logo.webp', 32768), 'alt' => $manifest['name']]];
        $references = [];
        foreach ($manifest['images'] as $image => $labels) {
            if (preg_match('/\A[a-z]+(?:-[a-z]+)*\z/', $image) !== 1) {
                throw new InvalidArgumentException('Invalid sample image key.');
            }
            $bytes = self::read($directory . '/' . $image . '.webp', MediaLibrary::MAX_BYTES);
            foreach (ContentLanguage::cases() as $language) {
                $locale = $language->value;
                $id = Uuid::v5($namespace, "$key:$image:$locale")->toRfc4122();
                $alt = $labels[$locale];
                if (!is_string($alt) || trim($alt) === '' || !mb_check_encoding($alt, 'UTF-8') || mb_strlen($alt) > 200) {
                    throw new InvalidArgumentException('Invalid sample alternative text.');
                }
                $media[$id] = ['bytes' => $bytes, 'alt' => $alt];
                $references[$locale][$image] = $id;
            }
        }
        $documents = [];
        foreach ($manifest['documents'] as $document) {
            $kind = ContentKind::from($document['kind']);
            $translations = [];
            foreach (ContentLanguage::cases() as $language) {
                $locale = $language->value;
                $data = $document[$locale];
                if (isset($data['blocks'])) {
                    $blocks = array_map(static fn (array $block): array => [
                        'type' => $block['type'],
                        'value' => $block['type'] === 'image' ? $references[$locale][$block['value']] : $block['value'],
                    ], $data['blocks']);
                } else {
                    $blocks = [
                        ['type' => 'heading', 'value' => $data['heading']],
                        ['type' => 'paragraph', 'value' => $data['detail']],
                    ];
                    foreach ($data['sections'] ?? [] as $section) {
                        $blocks[] = ['type' => 'heading', 'value' => $section['heading']];
                        $blocks[] = ['type' => 'paragraph', 'value' => $section['detail']];
                    }
                    if ($document['image'] !== null) {
                        $blocks[] = ['type' => 'image', 'value' => $references[$locale][$document['image']]];
                    }
                }
                $translations[$locale] = [
                    'draft' => new PageDraft($data['slug'], $data['title'], $data['lead']),
                    'terms' => $kind === ContentKind::Post ? new PostTerms($data['topic'], '') : null,
                    'blocks' => new ContentBlocks($blocks),
                    // Synthetic sample copies should stay out of public search.
                    'seo' => new SeoFields($data['title'], $data['lead'], false),
                ];
            }
            $documents[] = [
                'kind' => $kind,
                'menu' => $document['menu'] ?? ($kind === ContentKind::Page),
                'translations' => $translations,
            ];
        }

        return new self($theme, $manifest['name'], $logo, $documents, $media);
    }

    private static function read(string $path, int $limit): string
    {
        $content = is_file($path) && !is_link($path) && is_readable($path)
            ? file_get_contents($path, length: $limit + 1) : false;
        if ($content === false || $content === '' || strlen($content) > $limit) {
            throw new RuntimeException('Sample resource is unavailable or exceeds its size limit.');
        }

        return $content;
    }
}
