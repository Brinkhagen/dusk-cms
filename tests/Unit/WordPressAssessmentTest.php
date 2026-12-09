<?php

declare(strict_types=1);

namespace Dusk\Tests\Unit;

use Dusk\Content\Infrastructure\WordPressAssessment;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class WordPressAssessmentTest extends TestCase
{
    public function testSeparatelyCountsMigrationCandidatesAndRecordsNeedingReview(): void
    {
        $export = <<<'XML'
            <rss xmlns:wp="http://wordpress.org/export/1.2/">
              <channel><wp:wxr_version>1.2</wp:wxr_version>
                <item><wp:post_type>page</wp:post_type><wp:status>publish</wp:status>
                  <wp:postmeta><wp:meta_key>_elementor_data</wp:meta_key></wp:postmeta>
                  <wp:postmeta><wp:meta_key>_fl_builder_data</wp:meta_key></wp:postmeta>
                </item>
                <item><wp:post_type>post</wp:post_type><wp:status>draft</wp:status></item>
                <item><wp:post_type>attachment</wp:post_type><wp:status>inherit</wp:status></item>
                <item><wp:post_type>product</wp:post_type><wp:status>publish</wp:status></item>
                <item><wp:post_type>post</wp:post_type><wp:status>trash</wp:status></item>
                <item><wp:post_type>post</wp:post_type><wp:status>trash</wp:status>
                  <wp:post_password> </wp:post_password>
                </item>
                <item>
                  <wp:postmeta><wp:post_type>page</wp:post_type><wp:status>publish</wp:status></wp:postmeta>
                </item>
              </channel>
            </rss>
            XML;

        self::assertSame(
            [
                'reportVersion' => 1,
                'wxrVersion' => '1.2',
                'pages' => 1,
                'posts' => 1,
                'attachments' => 1,
                'skipped' => 4,
                'unsupportedType' => 2,
                'unsupportedStatus' => 1,
                'protectedContent' => 1,
                'layoutReview' => 1,
            ],
            WordPressAssessment::inspect($export),
        );
    }

    /** @return iterable<string, array{string}> */
    public static function invalidExports(): iterable
    {
        yield 'non-WXR XML' => ['<rss><channel/></rss>'];
        yield 'document type' => [
            '<!DOCTYPE rss><rss xmlns:wp="http://wordpress.org/export/1.2/"><channel>'
            . '<wp:wxr_version>1.2</wp:wxr_version></channel></rss>',
        ];
        yield 'duplicate publication status on a protected record' => [
            '<rss xmlns:wp="http://wordpress.org/export/1.2/"><channel><wp:wxr_version>1.2</wp:wxr_version>'
            . '<item><wp:post_type>page</wp:post_type><wp:status>publish</wp:status><wp:status>trash</wp:status>'
            . '<wp:post_password>fixture</wp:post_password></item></channel></rss>',
        ];
        yield 'ambiguous metadata after a known layout marker' => [
            '<rss xmlns:wp="http://wordpress.org/export/1.2/"><channel><wp:wxr_version>1.2</wp:wxr_version>'
            . '<item><wp:post_type>page</wp:post_type><wp:status>publish</wp:status>'
            . '<wp:postmeta><wp:meta_key>_elementor_data</wp:meta_key></wp:postmeta>'
            . '<wp:postmeta><wp:meta_key>fixture</wp:meta_key><wp:meta_key>duplicate</wp:meta_key></wp:postmeta>'
            . '</item></channel></rss>',
        ];
        yield 'size limit' => [str_repeat(' ', WordPressAssessment::MAX_BYTES + 1)];
    }

    #[DataProvider('invalidExports')]
    public function testRejectsUnsupportedInput(string $export): void
    {
        $this->expectException(InvalidArgumentException::class);
        WordPressAssessment::inspect($export);
    }
}
