<?php

declare(strict_types=1);

namespace Dusk\Extension\Domain;

use Dusk\Theme\Domain\ThemeProfile;
use InvalidArgumentException;

final readonly class RestrictedManifest
{
    public const string KIND = 'restricted';
    public const string CAPABILITY = 'theme.public_notice';
    public const string THEME_CAPABILITY = 'theme.appearance';

    /** @param array<string, string> $dependencies */
    private function __construct(
        public string $id,
        public string $name,
        public string $version,
        public int $api,
        public string $license,
        public array $dependencies,
        public ?string $notice,
        public ?ThemeProfile $profile,
    ) {
    }

    public static function fromFields(mixed $value): self
    {
        if (
            !is_array($value) || count($value) !== 10
            || ($value['schema'] ?? null) !== 1 || ($value['kind'] ?? null) !== self::KIND
            || !is_string($id = $value['id'] ?? null) || !self::validId($id)
            || !is_string($name = $value['name'] ?? null) || !self::plainText($name, 80)
            || !is_string($version = $value['version'] ?? null) || !self::validVersion($version)
            || !is_int($api = $value['api'] ?? null) || $api < 1 || $api > 999
            || !is_string($license = $value['license'] ?? null)
            || preg_match('/\A[A-Za-z0-9][A-Za-z0-9.+-]{0,46}\z/', $license) !== 1
            || !is_array($dependencies = $value['requires'] ?? null) || count($dependencies) > 8
        ) {
            throw new InvalidArgumentException('Invalid restricted extension manifest.');
        }

        $capabilities = $value['capabilities'] ?? null;
        $text = $value['notice'] ?? null;
        $nameOfProfile = $value['profile'] ?? null;
        $notice = $capabilities === [self::CAPABILITY] && is_string($text) && self::plainText($text, 240)
            ? $text : null;
        $profile = $capabilities === [self::THEME_CAPABILITY] && is_string($nameOfProfile)
            ? ThemeProfile::tryFrom($nameOfProfile) : null;
        if ($notice === null && $profile === null) {
            throw new InvalidArgumentException('Invalid restricted extension contribution.');
        }

        $requires = [];
        foreach ($dependencies as $dependency => $minimum) {
            if (
                !is_string($dependency) || !self::validId($dependency) || $dependency === $id
                || !is_string($minimum) || !self::validVersion($minimum)
            ) {
                throw new InvalidArgumentException('Invalid extension dependency.');
            }
            $requires[$dependency] = $minimum;
        }

        return new self($id, $name, $version, $api, $license, $requires, $notice, $profile);
    }

    public function capability(): string
    {
        return $this->profile === null ? self::CAPABILITY : self::THEME_CAPABILITY;
    }

    public static function validId(string $id): bool
    {
        return strlen($id) <= 36 && preg_match('/\A[a-z][a-z0-9-]*(?:\.[a-z][a-z0-9-]*)+\z/', $id) === 1;
    }

    public static function validVersion(string $version): bool
    {
        return preg_match('/\A(?:0|[1-9][0-9]{0,4})(?:\.(?:0|[1-9][0-9]{0,4})){2}\z/', $version) === 1;
    }

    private static function plainText(string $value, int $limit): bool
    {
        return trim($value) !== '' && mb_check_encoding($value, 'UTF-8')
            && mb_strlen($value, 'UTF-8') <= $limit && preg_match('/\p{C}/u', $value) === 0;
    }

    /** @return array{schema: int, kind: string, capabilities: list<string>, id: string, name: string,
     *     version: string, api: int, license: string, requires: array<string, string>,
     *     notice?: string, profile?: string}
     */
    public function fields(): array
    {
        return [
            'schema' => 1,
            'kind' => self::KIND,
            'capabilities' => [$this->capability()],
            'id' => $this->id,
            'name' => $this->name,
            'version' => $this->version,
            'api' => $this->api,
            'license' => $this->license,
            'requires' => $this->dependencies,
        ] + ($this->profile !== null ? ['profile' => $this->profile->value] : ['notice' => (string) $this->notice]);
    }
}
