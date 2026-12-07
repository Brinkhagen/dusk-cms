<?php

declare(strict_types=1);

namespace Dusk\Tests\Unit;

use Dusk\Theme\Domain\BundledThemeManifest;
use Dusk\Theme\Domain\ThemeView;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class BundledThemeManifestTest extends TestCase
{
    public function testTheShippedManifestOnlySelectsPackagedTemplatesAndStyles(): void
    {
        $theme = BundledThemeManifest::fromJson(self::source());
        self::assertSame('brinkhagen.default', $theme->id);
        $root = dirname(__DIR__, 2);
        foreach (ThemeView::cases() as $view) {
            self::assertFileExists($root . '/src/Theme/Presentation/templates/' . $theme->template($view));
        }
        self::assertFileExists($root . '/public' . $theme->stylesheet);
    }

    #[DataProvider('invalidManifests')]
    public function testInvalidOrUnsupportedManifestsAreRejected(string $source): void
    {
        $this->expectException(InvalidArgumentException::class);
        BundledThemeManifest::fromJson($source);
    }

    /** @return iterable<string, list<string>> */
    public static function invalidManifests(): iterable
    {
        $source = self::source();
        yield 'oversized' => [str_repeat(' ', 4097)];
        yield 'invalid JSON' => ['{'];
        yield 'unsupported API version' => [str_replace('"api": 1', '"api": 2', $source)];
        yield 'external stylesheet' => [str_replace('/styles/site.css', 'https://example.test/x.css', $source)];
        yield 'invalid local asset' => [str_replace('/styles/site.css', '/styles/../private.css', $source)];
        yield 'non-template file' => [str_replace('home.html.twig', 'home.php', $source)];
        yield 'template path outside theme' => [str_replace('home.html.twig', '../home.html.twig', $source)];
        yield 'unknown view' => [str_replace('"home":', '"missing":', $source)];
        yield 'unknown capability declaration' => [str_replace('"api": 1', '"api": 1, "scripts": []', $source)];
    }

    private static function source(): string
    {
        $source = file_get_contents(dirname(__DIR__, 2) . '/src/Theme/Presentation/dusk.json');
        self::assertIsString($source);

        return $source;
    }
}
