<?php

declare(strict_types=1);

namespace Dusk\Theme\Infrastructure;

use Doctrine\DBAL\Connection;
use Dusk\Shared\Infrastructure\Database\DatabaseConfigFile;
use Dusk\Shared\Infrastructure\Database\DatabaseConnection;
use Dusk\Theme\Domain\SiteAppearance;
use Dusk\Theme\Domain\StandardTheme;
use InvalidArgumentException;
use RuntimeException;
use Throwable;

/**
 * @phpstan-type Options array{mode: string, palette: string, layout: string}
 * @phpstan-type State array{revision: int, active: StandardTheme, settings: array<string, Options>}
 */
final readonly class StandardThemeSettings
{
    public function __construct(private DatabaseConfigFile $configuration)
    {
    }

    /** @return State */
    public function current(): array
    {
        $config = $this->configuration->resolve();
        $connection = DatabaseConnection::open($config);
        try {
            return $this->read($connection, $config->table('theme_collection'));
        } finally {
            $connection->close();
        }
    }

    /** @return array{StandardTheme, SiteAppearance} */
    public function select(SiteAppearance $identity, ?StandardTheme $preview = null): array
    {
        try {
            $state = $this->current();
            $theme = $preview ?? $state['active'];
            $options = $state['settings'][$theme->value] ?? null;
            if ($theme === StandardTheme::Default && $options === null) {
                return [$theme, $identity];
            }
            $options ??= $theme->defaults();

            return [$theme, new SiteAppearance(
                $identity->name,
                $identity->tagline,
                $options['mode'],
                $options['palette'],
                $options['layout'],
                $identity->logo,
            )];
        } catch (Throwable) {
            return [StandardTheme::Default, $identity];
        }
    }

    public function change(int $revision, StandardTheme $theme, string $action, mixed $rawOptions): bool
    {
        $options = $action === 'configure' ? self::options($rawOptions) : null;
        if (
            !in_array($action, ['activate', 'configure', 'reset'], true)
            || $action !== 'configure' && $rawOptions !== null
        ) {
            throw new InvalidArgumentException('Invalid theme action.');
        }
        $config = $this->configuration->resolve();
        $table = $config->table('theme_collection');
        $connection = DatabaseConnection::open($config);
        try {
            return $connection->transactional(function (Connection $session) use (
                $table,
                $revision,
                $theme,
                $action,
                $options,
            ): bool {
                $state = $this->read($session, $table, lock: true);
                if ($revision !== $state['revision']) {
                    return false;
                }
                $active = $action === 'activate' ? $theme : $state['active'];
                if ($options !== null) {
                    $state['settings'][$theme->value] = $options;
                } elseif ($action === 'reset') {
                    unset($state['settings'][$theme->value]);
                }
                $session->update($table, [
                    'revision' => $revision + 1,
                    'active_theme' => $active->value,
                    'settings' => json_encode(['schema' => 1, 'themes' => $state['settings']], JSON_THROW_ON_ERROR),
                ], ['id' => 1]);

                return true;
            });
        } finally {
            $connection->close();
        }
    }

    /** @return State */
    private function read(Connection $connection, string $table, bool $lock = false): array
    {
        $row = $connection->fetchAssociative("SELECT revision, active_theme, settings FROM $table WHERE id = 1"
            . ($lock ? ' FOR UPDATE' : ''));
        if (
            $row === false || !is_numeric($row['revision']) || !is_string($row['settings'])
            || !is_string($row['active_theme'])
        ) {
            throw new RuntimeException('Invalid theme collection.');
        }
        $data = json_decode($row['settings'], true, depth: 4, flags: JSON_THROW_ON_ERROR);
        if (
            !is_array($data) || count($data) !== 2 || ($data['schema'] ?? null) !== 1
            || !is_array($themes = $data['themes'] ?? null) || count($themes) > count(StandardTheme::cases())
        ) {
            throw new RuntimeException('Invalid theme settings.');
        }
        $preferences = [];
        foreach ($themes as $id => $options) {
            if (!is_string($id) || StandardTheme::tryFrom($id) === null) {
                throw new RuntimeException('Invalid standard theme identifier.');
            }
            $preferences[$id] = self::options($options);
        }

        return [
            'revision' => (int) $row['revision'],
            'active' => StandardTheme::tryFrom($row['active_theme']) ?? StandardTheme::Default,
            'settings' => $preferences,
        ];
    }

    /** @return Options */
    private static function options(mixed $value): array
    {
        if (
            !is_array($value) || count($value) !== 3
            || !is_string($mode = $value['mode'] ?? null) || !in_array($mode, ['system', 'light', 'dark'], true)
            || !is_string($palette = $value['palette'] ?? null) || !in_array($palette, ['ink', 'paper', 'copper'], true)
            || !is_string($layout = $value['layout'] ?? null)
            || !in_array($layout, ['grid', 'list', 'showcase', 'product'], true)
        ) {
            throw new InvalidArgumentException('Invalid standard theme options.');
        }

        return compact('mode', 'palette', 'layout');
    }
}
