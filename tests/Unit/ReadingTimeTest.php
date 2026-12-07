<?php

declare(strict_types=1);

namespace Dusk\Tests\Unit;

use Dusk\Extension\Infrastructure\ReadingTimeExtension;
use PHPUnit\Framework\TestCase;

final class ReadingTimeTest extends TestCase
{
    public function testTheBundledModuleUsesOnlyTheDeclaredProjection(): void
    {
        $reading = new ReadingTimeExtension();
        self::assertNull($reading->minutes(['', ' ']));
        self::assertSame(1, $reading->minutes(['Öffentlich sichtbarer Text']));
        self::assertSame(2, $reading->minutes([str_repeat('word ', 220), 'additional']));
        self::assertNull($reading->minutes(["\xFF"]));
    }

    public function testTheManifestCannotAddCapabilitiesOrExecutableEntries(): void
    {
        $manifest = file_get_contents(dirname(__DIR__, 2) . '/src/Extension/Bundled/ReadingTime/dusk.json');
        self::assertIsString($manifest);
        self::assertTrue(ReadingTimeExtension::allowsPublishedText($manifest));
        self::assertFalse(ReadingTimeExtension::allowsPublishedText(
            str_replace('["content.published_text"]', '["content.published_text", "content.write"]', $manifest),
        ));
        self::assertFalse(ReadingTimeExtension::allowsPublishedText(
            str_replace('["content.published_text"]', '["content.read_private"]', $manifest),
        ));
        self::assertFalse(ReadingTimeExtension::allowsPublishedText(
            str_replace('"api": 1', '"api": 1, "entry": "plugin.php"', $manifest),
        ));
    }
}
