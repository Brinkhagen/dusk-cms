<?php

declare(strict_types=1);

namespace Dusk\Tests\Unit;

use Doctrine\DBAL\Connection;
use Dusk\Content\Domain\ContentKind;
use Dusk\Content\Domain\ContentLanguage;
use Dusk\Content\Infrastructure\PublishedPostQuery;
use Dusk\Shared\Infrastructure\Database\DatabaseConfig;
use PHPUnit\Framework\TestCase;

final class PublishedPostQueryTest extends TestCase
{
    public function testListingPreservesFiltersAndPublicResultShape(): void
    {
        $database = $this->createMock(Connection::class);
        $config = new DatabaseConfig('localhost', 3306, 'dusk_test', 'test', 'test');
        $database->expects(self::once())
            ->method('fetchAllAssociative')
            ->with(
                self::stringContains('ORDER BY i.public_id DESC LIMIT 51'),
                [ContentKind::Post->value, ContentLanguage::German->value, 'cursor', 1, 'news', 1, 'tag'],
            )
            ->willReturn([
                [
                    'id' => 'post-1', 'slug' => 'first', 'title' => 'First', 'summary' => ' Text ',
                    'topic' => 'news', 'cover' => 'image-1', 'alt' => 'Alt', 'width' => '640', 'height' => 480,
                ],
                [
                    'id' => 'post-2', 'slug' => 'second', 'title' => 'Second', 'summary' => '',
                    'topic' => null, 'cover' => null, 'alt' => null, 'width' => null, 'height' => null,
                ],
            ]);

        self::assertSame([
            [
                'id' => 'post-1', 'slug' => 'first', 'title' => 'First', 'summary' => 'Text', 'category' => 'news',
                'cover' => ['id' => 'image-1', 'alt' => 'Alt', 'width' => 640, 'height' => 480],
            ],
            [
                'id' => 'post-2', 'slug' => 'second', 'title' => 'Second', 'summary' => '', 'category' => '',
                'cover' => null,
            ],
        ], PublishedPostQuery::fetch($database, $config, 'cursor', 'news', 'tag', ContentLanguage::German));
    }

    public function testEmptyFiltersPreserveInitialCursor(): void
    {
        $database = $this->createMock(Connection::class);
        $config = new DatabaseConfig('localhost', 3306, 'dusk_test', 'test', 'test');
        $database->expects(self::once())
            ->method('fetchAllAssociative')
            ->with(
                self::stringContains('ORDER BY i.public_id DESC LIMIT 51'),
                [ContentKind::Post->value, ContentLanguage::English->value, '~', 0, '', 0, ''],
            )
            ->willReturn([]);

        self::assertSame([], PublishedPostQuery::fetch($database, $config, '', '', ''));
    }
}
