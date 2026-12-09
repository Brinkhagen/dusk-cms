<?php

declare(strict_types=1);

use Doctrine\DBAL\Connection;
use Dusk\Content\Domain\ContentBlocks;
use Dusk\Content\Domain\ContentKind;
use Dusk\Content\Domain\ContentLanguage;
use Dusk\Content\Infrastructure\Pages;
use Dusk\Identity\Infrastructure\OwnerCredentials;
use Dusk\Installer\Infrastructure\SetupAuthorization;
use Dusk\Media\Infrastructure\MediaLibrary;
use Dusk\Shared\Infrastructure\Database\DatabaseConfigFile;
use Dusk\Theme\Domain\SiteAppearance;
use Dusk\Theme\Infrastructure\Navigation;
use Dusk\Theme\Infrastructure\SiteIdentity;
use Dusk\Theme\Infrastructure\StandardThemeSettings;

try {
    if (
        PHP_SAPI !== 'cli' || $argc !== 3 || getenv('DUSK_DEMO_PROVISION', true) !== '1'
        || ($project = realpath($argv[2])) === false || !is_file($project . '/vendor/autoload.php')
        || !is_dir($project . '/var/setup')
    ) {
        throw new RuntimeException('An explicitly enabled private demo installation is required.');
    }
    require $project . '/vendor/autoload.php';
    require __DIR__ . '/SampleSite.php';
    umask(0077);
    $configuration = new DatabaseConfigFile($project);
    $database = $configuration->resolve();
    if ($database->name !== 'dusk_demo' || preg_match('/\Adusk_demo_[a-f0-9]{16}_\z/', $database->prefix) !== 1) {
        throw new RuntimeException('A dedicated demo database is required.');
    }

    $lockPath = $project . '/var/.demo-seed.lock';
    $lock = is_link($lockPath) ? false : fopen($lockPath, 'c+b');
    if ($lock === false || !flock($lock, LOCK_EX | LOCK_NB)) {
        throw new RuntimeException('The demo seed is locked.');
    }
    $sample = SampleSite::load($argv[1]);
    $credentials = json_decode(stream_get_contents(STDIN, 2049), true, depth: 3, flags: JSON_THROW_ON_ERROR);
    if (!is_string($credentials['email'] ?? null) || !is_string($credentials['password'] ?? null)) {
        throw new RuntimeException('The installation owner must authorize the seed.');
    }
    $account = new OwnerCredentials(new SetupAuthorization($project . '/var/setup'))
        ->verify($database, $credentials['email'], $credentials['password']);
    unset($credentials);
    if ($account === null || !in_array('ROLE_OWNER', $account->getRoles(), true)) {
        throw new RuntimeException('The installation owner must authorize the seed.');
    }

    $actor = $account->getUserIdentifier();
    $pages = new Pages($configuration);
    $media = new MediaLibrary($project, $configuration);
    $navigation = new Navigation($configuration);
    $identity = new SiteIdentity($configuration);
    $themes = new StandardThemeSettings($configuration);
    if (
        $media->list('') !== [] || $identity->current()['revision'] !== 0
        || $navigation->current()['revision'] !== 0 || $themes->current()['revision'] !== 0
    ) {
        throw new RuntimeException('Sample initialization requires a clean instance.');
    }
    foreach (ContentLanguage::cases() as $language) {
        foreach (ContentKind::cases() as $kind) {
            if ($pages->list('', false, $kind, $language) !== [] || $pages->list('', true, $kind, $language) !== []) {
                throw new RuntimeException('A non-empty site cannot be overwritten by the demo initializer.');
            }
        }
    }

    [$publication, $logo] = $media->importWith(
        $sample->media,
        $actor,
        static function (Connection $transaction, array $newMedia) use ($sample, $pages, $actor): array {
            $entries = [];
            foreach ($sample->documents as ['kind' => $kind, 'menu' => $menu, 'translations' => $translations]) {
                $id = null;
                foreach (ContentLanguage::cases() as $language) {
                    $data = $translations[$language->value];
                    $blocks = new ContentBlocks(array_map(
                        static fn (array $block): array => [
                            'type' => $block['type'],
                            'value' => $block['type'] === 'image' ? $newMedia[$block['value']] : $block['value'],
                        ],
                        $data['blocks']->items,
                    ));
                    $id = $pages->create(
                        $data['draft'],
                        $actor,
                        $kind,
                        $data['terms'],
                        $blocks,
                        $data['seo'],
                        $language,
                        translationOf: $id,
                        transaction: $transaction,
                    );
                    $entries[] = [$id, $kind, $language, $menu];
                }
            }

            return [$entries, $newMedia[$sample->logo]];
        },
    );
    $destinations = [];
    foreach ($publication as [$id, $kind, $language, $menu]) {
        $draft = $pages->draft($id, $kind, $language);
        if ($draft === null || !$pages->publish($id, $draft['revision'], $kind, $language)) {
            throw new RuntimeException('The sample publication was interrupted.');
        }
        if ($menu) {
            $destinations[$id] = $id;
        }
    }
    if (
        !$identity->save(0, new SiteAppearance(name: $sample->name, mode: $argv[1] === 'dusk' ? 'light' : 'system',
            layout: $argv[1] === 'dusk' ? 'product' : 'grid', logo: $logo))
        || !$navigation->save(0, array_values($destinations))
        || !$themes->change(0, $sample->theme, 'activate', null)
        || ($argv[1] === 'forma' && !$themes->change(1, $sample->theme, 'configure', ['layout' => 'showcase'] + $sample->theme->defaults()))
    ) {
        throw new RuntimeException('The sample appearance changed unexpectedly.');
    }

    fclose($lock);
    fwrite(STDOUT, "Native demo sample installed.\n");
} catch (Throwable) {
    fwrite(STDERR, "Demo sample initialization failed. Discard the private instance before retrying.\n");
    exit(1);
}
