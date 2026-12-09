<?php

declare(strict_types=1);

use Dusk\Content\Infrastructure\PortableMedia;

require __DIR__ . '/../../vendor/autoload.php';
require __DIR__ . '/SampleSite.php';

$temporary = null;
$result = 0;
try {
    if (PHP_SAPI !== 'cli' || $argc !== 3 || file_exists($argv[2])) {
        throw new RuntimeException('A theme and a new ZIP path are required.');
    }
    $sample = SampleSite::load($argv[1]);
    $temporary = tempnam(dirname($argv[2]), '.dusk-sample-');
    $zip = new ZipArchive();
    if ($temporary === false || $zip->open($temporary, ZipArchive::OVERWRITE) !== true) {
        throw new RuntimeException('Unable to create the sample download.');
    }
    foreach ($sample->documents as ['kind' => $kind, 'translations' => $translations]) {
        foreach ($translations as $language => ['draft' => $draft, 'terms' => $terms, 'blocks' => $blocks, 'seo' => $seo]) {
            $assets = [];
            foreach ($blocks->items as ['type' => $type, 'value' => $id]) {
                if ($type === 'image' && !isset($assets[$id])) {
                    $media = $sample->media[$id];
                    $assets[$id] = [
                        'id' => $id,
                        'alt' => $media['alt'],
                        'sha256' => hash('sha256', $media['bytes']),
                        'base64' => base64_encode($media['bytes']),
                    ];
                }
            }
            $transfer = [
                'format' => 'dusk-content',
                'schema' => $assets === [] ? 1 : 2,
                'kind' => $kind->value,
                'slug' => $draft->slug,
                'title' => $draft->title,
                'body' => $draft->body,
                'blocks' => $blocks->items,
                'category' => $terms?->category ?? '',
                'tags' => $terms?->tags ?? [],
                'seo' => $seo,
            ];
            if ($assets !== []) {
                $transfer['assets'] = array_values($assets);
            }
            $json = json_encode($transfer, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            if (
                strlen($json) > PortableMedia::MAX_BODY_BYTES
                || !$zip->addFromString("$language/{$kind->value}/{$draft->slug}.json", $json . "\n")
            ) {
                throw new RuntimeException('Unable to package a native content document.');
            }
        }
    }
    if (
        !$zip->addFromString('branding/logo.webp', $sample->media[$sample->logo]['bytes'])
        || !$zip->addFile(__DIR__ . '/content/PROVENANCE.md', 'PROVENANCE.md')
        || !$zip->addFile(__DIR__ . '/../../LICENSE', 'LICENSE.txt')
        || !$zip->close() || !link($temporary, $argv[2])
    ) {
        throw new RuntimeException('Unable to finalize the sample download.');
    }
    fwrite(STDOUT, "Native sample download created.\n");
} catch (Throwable) {
    fwrite(STDERR, "Sample export failed. Use a known theme and a new output path.\n");
    $result = 1;
} finally {
    if (is_string($temporary)) {
        unlink($temporary);
    }
}
exit($result);
