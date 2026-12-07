<?php

declare(strict_types=1);

namespace Dusk\Tests\Unit;

use DomainException;
use Dusk\Extension\Domain\RestrictedCatalog;
use Dusk\Extension\Domain\RestrictedManifest;
use Dusk\Extension\Domain\TrustedPackageRequiresReview;
use Dusk\Extension\Infrastructure\RestrictedPackageReader;
use Dusk\Theme\Domain\ThemeProfile;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;
use ZipArchive;

final class RestrictedPackagesTest extends TestCase
{
    /** @param array<string, string> $dependencies
     *  @return array{manifest: RestrictedManifest, licenseText: string, digest: string}
     */
    private static function version(string $id, string $version, array $dependencies = [], int $api = 1): array
    {
        return [
            'manifest' => RestrictedManifest::fromFields([
                'schema' => 1,
                'kind' => 'restricted',
                'id' => $id,
                'name' => 'Notice',
                'version' => $version,
                'api' => $api,
                'capabilities' => [RestrictedManifest::CAPABILITY],
                'license' => 'GPL-3.0-or-later',
                'requires' => $dependencies,
                'notice' => 'Package ' . $id,
            ]),
            'licenseText' => 'Synthetic fixture.',
            'digest' => str_repeat('a', 64),
        ];
    }

    /** @param array<string, mixed> $manifest
     *  @param array<string, string> $additional
     */
    private static function read(array $manifest, array $additional = [], bool $nonRegular = false): string
    {
        $file = tempnam(sys_get_temp_dir(), 'dusk-test-package-');
        self::assertIsString($file);
        try {
            $zip = new ZipArchive();
            self::assertSame(true, $zip->open($file, ZipArchive::OVERWRITE));
            self::assertTrue($zip->addFromString('dusk.json', json_encode($manifest, JSON_THROW_ON_ERROR)));
            self::assertTrue($zip->addFromString('LICENSE.txt', 'Synthetic fixture.'));
            if ($nonRegular) {
                self::assertTrue($zip->setExternalAttributesName('LICENSE.txt', ZipArchive::OPSYS_UNIX, 0120777 << 16));
            }
            foreach ($additional as $name => $payload) {
                self::assertTrue($zip->addFromString($name, $payload));
            }
            self::assertTrue($zip->close());

            return new RestrictedPackageReader()->read($file)['manifest']->id;
        } finally {
            unlink($file);
        }
    }

    public function testAnArchiveWithOnlyManifestAndLicenseCanBeRead(): void
    {
        self::assertSame('example.notice', self::read(self::version('example.notice', '1.0.0')['manifest']->fields()));
    }

    public function testAnUnexpectedEntryPreventsRestrictedRegistration(): void
    {
        $this->expectException(InvalidArgumentException::class);
        self::read(
            self::version('example.notice', '1.0.0')['manifest']->fields(),
            ['unexpected.txt' => 'Extra content.'],
        );
    }

    public function testANonRegularEntryIsRejected(): void
    {
        $this->expectException(InvalidArgumentException::class);
        self::read(self::version('example.notice', '1.0.0')['manifest']->fields(), nonRegular: true);
    }

    public function testTrustedPhpDoesNotEnterTheRestrictedPath(): void
    {
        $this->expectException(TrustedPackageRequiresReview::class);
        $fields = self::version('example.notice', '1.0.0')['manifest']->fields();
        self::read(['kind' => 'trusted-php'] + $fields);
    }

    public function testLifecycleRequiresPermissionAndAnActiveCompatibleDependency(): void
    {
        $catalog = new RestrictedCatalog();
        $grants = [RestrictedManifest::CAPABILITY];
        $catalog->register(self::version('example.base', '1.0.0'));
        $catalog->register(self::version('example.notice', '2.0.0', ['example.base' => '1.0.0']));
        $catalog->change('example.base', '1.0.0', 'install', []);
        $catalog->change('example.notice', '2.0.0', 'install', []);
        self::assertSame([], $catalog->notices());
        $this->deny(static fn () => $catalog->change('example.notice', '2.0.0', 'activate', $grants));
        $this->deny(static fn () => $catalog->change('example.base', '1.0.0', 'activate', []));
        $catalog->change('example.base', '1.0.0', 'activate', $grants);
        $catalog->change('example.notice', '2.0.0', 'activate', $grants);
        $catalog = RestrictedCatalog::decode($catalog->encode());
        self::assertSame(['Package example.base', 'Package example.notice'], $catalog->notices());
        $this->deny(static fn () => $catalog->change('example.base', '1.0.0', 'deactivate', []));
        $catalog->change('example.notice', '2.0.0', 'deactivate', []);
        $catalog->change('example.notice', '2.0.0', 'uninstall', []);
        $catalog->change('example.notice', '2.0.0', 'remove', []);
        self::assertCount(1, $catalog->listing());
        self::assertSame(['Package example.base'], $catalog->notices());
    }

    public function testVersionConflictsAndCompatibilityFailClosed(): void
    {
        $catalog = new RestrictedCatalog();
        $grants = [RestrictedManifest::CAPABILITY];
        $catalog->register(self::version('example.notice', '1.0.0'));
        $catalog->register(self::version('example.notice', '2.0.0'));
        $catalog->register(self::version('example.incompatible', '1.0.0', api: 2));
        $this->deny(static fn () => $catalog->register(self::version('example.notice', '1.0.0')));
        $this->deny(static fn () => $catalog->change('example.incompatible', '1.0.0', 'install', []));
        $catalog->change('example.notice', '1.0.0', 'install', []);
        $catalog->change('example.notice', '2.0.0', 'install', []);
        $catalog->change('example.notice', '1.0.0', 'activate', $grants);
        $this->deny(static fn () => $catalog->change('example.notice', '2.0.0', 'activate', $grants));
        $catalog->change('example.notice', '1.0.0', 'deactivate', []);
        $catalog->change('example.notice', '2.0.0', 'activate', $grants);
        $catalog->change('example.notice', '2.0.0', 'deactivate', []);
        $catalog->change('example.notice', '1.0.0', 'activate', $grants);
        self::assertSame(['Package example.notice'], $catalog->notices());
    }

    public function testCyclicOrInvalidStoredDependenciesWithholdAllAffectedNotices(): void
    {
        $first = self::version('example.first', '1.0.0', ['example.second' => '1.0.0']);
        $second = self::version('example.second', '1.0.0', ['example.first' => '1.0.0']);
        $catalog = new RestrictedCatalog([
            'example.first@1.0.0' => $first + ['state' => 'active'],
            'example.second@1.0.0' => $second + ['state' => 'active'],
        ]);
        self::assertSame([], $catalog->notices());
        $this->deny(static fn () => $catalog->register(self::version('brinkhagen.default', '1.0.0')));
    }

    public function testThemeActivationRequiresTheExactGrantAndCanRestoreTheDefault(): void
    {
        $catalog = new RestrictedCatalog();
        $grants = [RestrictedManifest::THEME_CAPABILITY];
        foreach (['forest', 'harbor'] as $profile) {
            $id = 'example.' . $profile;
            $package = self::version($id, '1.0.0');
            $fields = $package['manifest']->fields();
            unset($fields['notice']);
            $fields['capabilities'] = $grants;
            $fields['profile'] = $profile;
            self::assertSame($id, self::read($fields));
            $package['manifest'] = RestrictedManifest::fromFields($fields);
            $catalog->register($package);
            $catalog->change($id, '1.0.0', 'install', []);
        }
        $this->deny(static fn () => $catalog->change('example.forest', '1.0.0', 'activate', [
            RestrictedManifest::CAPABILITY,
        ]));
        $catalog->change('example.forest', '1.0.0', 'activate', $grants);
        self::assertSame(ThemeProfile::Forest, RestrictedCatalog::decode($catalog->encode())->themeProfile());
        self::assertSame([], $catalog->notices());
        $this->deny(static fn () => $catalog->change('example.harbor', '1.0.0', 'activate', $grants));
        $catalog->change('example.forest', '1.0.0', 'deactivate', []);
        self::assertNull($catalog->themeProfile());
        $catalog->change('example.harbor', '1.0.0', 'activate', $grants);
        self::assertSame(ThemeProfile::Harbor, $catalog->themeProfile());
    }

    public function testUnknownThemeProfileIsRejected(): void
    {
        $fields = self::version('example.theme', '1.0.0')['manifest']->fields();
        unset($fields['notice']);
        $fields['capabilities'] = [RestrictedManifest::THEME_CAPABILITY];
        $fields['profile'] = '/external-theme.css';
        $this->expectException(InvalidArgumentException::class);
        RestrictedManifest::fromFields($fields);
    }

    private function deny(callable $action): void
    {
        try {
            $action();
            self::fail('An invalid extension operation was accepted.');
        } catch (DomainException $error) {
            self::assertNotSame('', $error->getMessage());
        }
    }
}
