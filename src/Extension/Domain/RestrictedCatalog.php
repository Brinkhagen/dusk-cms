<?php

declare(strict_types=1);

namespace Dusk\Extension\Domain;

use DomainException;
use Dusk\Theme\Domain\ThemeProfile;
use InvalidArgumentException;
use RuntimeException;

/**
 * @phpstan-type Package array{manifest: RestrictedManifest, licenseText: string, digest: string, state: string}
 */
final class RestrictedCatalog
{
    public const int LIMIT = 24;
    private const int HOST_API = 1;

    /** @param array<string, Package> $packages */
    public function __construct(private array $packages = [])
    {
    }

    public static function decode(string $source): self
    {
        $data = json_decode($source, true, depth: 12, flags: JSON_THROW_ON_ERROR);
        if (!is_array($data) || !array_is_list($data) || count($data) > self::LIMIT) {
            throw new RuntimeException('Invalid extension catalog.');
        }
        $packages = [];
        foreach ($data as $row) {
            if (
                !is_array($row) || !is_string($row['licenseText'] ?? null)
                || !is_string($row['digest'] ?? null) || preg_match('/\A[0-9a-f]{64}\z/', $row['digest']) !== 1
                || !in_array($row['state'] ?? null, ['registered', 'installed', 'active'], true)
            ) {
                throw new RuntimeException('Invalid extension record.');
            }
            $manifest = RestrictedManifest::fromFields($row['manifest'] ?? null);
            $key = self::key($manifest->id, $manifest->version);
            if (isset($packages[$key])) {
                throw new RuntimeException('Duplicate extension record.');
            }
            $packages[$key] = [
                'manifest' => $manifest,
                'licenseText' => $row['licenseText'],
                'digest' => $row['digest'],
                'state' => $row['state'],
            ];
        }

        return new self($packages);
    }

    /** @param array{manifest: RestrictedManifest, licenseText: string, digest: string} $package */
    public function register(array $package): void
    {
        $manifest = $package['manifest'];
        $key = self::key($manifest->id, $manifest->version);
        if (
            in_array(
                $manifest->id,
                ['brinkhagen.reading-time', 'brinkhagen.default', 'brinkhagen.trusted-credit'],
                true,
            )
            || isset($this->packages[$key]) || count($this->packages) >= self::LIMIT
        ) {
            throw new DomainException('Package identifier or version is already reserved, or the catalog is full.');
        }
        $this->packages[$key] = $package + ['state' => 'registered'];
    }

    /** @param list<string> $grants */
    public function change(string $id, string $version, string $action, array $grants): void
    {
        $key = self::key($id, $version);
        $package = $this->packages[$key] ?? throw new DomainException('The extension version is not registered.');
        $required = match ($action) {
            'install', 'remove' => 'registered',
            'activate', 'uninstall' => 'installed',
            'deactivate' => 'active',
            default => throw new InvalidArgumentException('Unknown extension action.'),
        };
        if ($package['state'] !== $required) {
            throw new DomainException('The action does not match the current extension state.');
        }
        if ($action === 'activate') {
            if (
                $grants !== [$package['manifest']->capability()]
                || $this->activationIssues($package['manifest']) !== []
            ) {
                throw new DomainException('Activation requires compatible dependencies and explicit permission.');
            }
        } elseif ($grants !== []) {
            throw new InvalidArgumentException('Only activation accepts permissions.');
        }
        if ($action === 'install' && $package['manifest']->api !== self::HOST_API) {
            throw new DomainException('This extension requires an unsupported host API.');
        }
        if ($action === 'deactivate') {
            foreach ($this->packages as $other) {
                if ($other['state'] === 'active' && isset($other['manifest']->dependencies[$id])) {
                    throw new DomainException('Deactivate the dependent extensions first.');
                }
            }
        }
        if ($action === 'remove') {
            unset($this->packages[$key]);

            return;
        }

        $this->packages[$key]['state'] = match ($action) {
            'install', 'deactivate' => 'installed',
            'activate' => 'active',
            'uninstall' => 'registered',
        };
    }

    /** @return list<string> */
    private function activationIssues(RestrictedManifest $manifest): array
    {
        $issues = $manifest->api === self::HOST_API ? [] : ['Unsupported host API version.'];
        $active = [];
        $otherTheme = false;
        foreach ($this->packages as $entry) {
            if ($entry['state'] === 'active') {
                $other = $entry['manifest'];
                $active[$other->id] = $other->version;
                $otherTheme = $otherTheme || ($other->id !== $manifest->id && $other->profile !== null);
            }
        }
        if (isset($active[$manifest->id]) && $active[$manifest->id] !== $manifest->version) {
            $issues[] = 'Deactivate the active version first.';
        }
        if ($manifest->profile !== null && $otherTheme) {
            $issues[] = 'Deactivate the active theme package first.';
        }
        $usable = $this->usableVersions();
        foreach ($manifest->dependencies as $id => $version) {
            if (($usable[$id] ?? null) !== $version) {
                $issues[] = 'Requires an active ' . $id . ' ' . $version . '.';
            }
        }

        return $issues;
    }

    /** @return list<string> */
    public function notices(): array
    {
        $notices = [];
        $usable = $this->usableVersions();
        foreach ($this->packages as $package) {
            $manifest = $package['manifest'];
            if ($manifest->notice !== null && ($usable[$manifest->id] ?? null) === $manifest->version) {
                $notices[] = $manifest->notice;
            }
        }

        return $notices;
    }

    public function themeProfile(): ?ThemeProfile
    {
        $profile = null;
        $usable = $this->usableVersions();
        foreach ($this->packages as $package) {
            $manifest = $package['manifest'];
            if ($manifest->profile === null || ($usable[$manifest->id] ?? null) !== $manifest->version) {
                continue;
            }
            if ($profile !== null) {
                return null;
            }
            $profile = $manifest->profile;
        }

        return $profile;
    }

    /** @return array<string, string> */
    private function usableVersions(): array
    {
        $active = [];
        $conflicts = [];
        foreach ($this->packages as $package) {
            $manifest = $package['manifest'];
            if ($package['state'] !== 'active' || $manifest->api !== self::HOST_API) {
                continue;
            }
            if (isset($active[$manifest->id])) {
                $conflicts[$manifest->id] = true;
            }
            $active[$manifest->id] = $manifest;
        }
        $pending = array_diff_key($active, $conflicts);
        $usable = [];
        do {
            $remaining = count($pending);
            foreach ($pending as $id => $manifest) {
                if (array_diff_assoc($manifest->dependencies, $usable) === []) {
                    $usable[$id] = $manifest->version;
                    unset($pending[$id]);
                }
            }
        } while (count($pending) < $remaining);

        return $usable;
    }

    public function encode(): string
    {
        return json_encode($this->rows(), JSON_THROW_ON_ERROR);
    }

    /** @return list<array<string, mixed>> */
    public function listing(): array
    {
        $entries = [];
        foreach ($this->packages as $package) {
            $entries[] = [
                'manifest' => $package['manifest']->fields(),
                'state' => $package['state'],
                'digest' => $package['digest'],
                'licenseText' => $package['licenseText'],
                'issues' => $this->activationIssues($package['manifest']),
            ];
        }

        return $entries;
    }

    /** @return list<array<string, mixed>> */
    private function rows(): array
    {
        return array_values(array_map(static fn (array $package): array => [
            'manifest' => $package['manifest']->fields(),
            'state' => $package['state'],
            'digest' => $package['digest'],
            'licenseText' => $package['licenseText'],
        ], $this->packages));
    }

    private static function key(string $id, string $version): string
    {
        return $id . '@' . $version;
    }
}
