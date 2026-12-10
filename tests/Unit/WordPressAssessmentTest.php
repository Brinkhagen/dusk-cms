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
                'draftsReady' => 0,
                'manualReview' => 2,
            ],
            WordPressAssessment::inspect($export),
        );
    }

    public function testPlansNativeDraftsAndLeavesShortcodesForManualConversion(): void
    {
        $export = <<<'XML'
            <rss xmlns:wp="http://wordpress.org/export/1.2/" xmlns:content="http://purl.org/rss/1.0/modules/content/">
              <channel><wp:wxr_version>1.2</wp:wxr_version>
                <item><title>WordPress article</title><wp:post_name>wp-article</wp:post_name>
                  <wp:post_type>post</wp:post_type><wp:status>publish</wp:status>
                  <content:encoded><![CDATA[<p>A &amp; <strong>B</strong>.</p><script>doNotUse()</script>
                    <p><a href="https://example.test/hidden">Readable link text</a></p>
                    <table><caption>Comparison</caption><tr><th>One</th><th>Two</th></tr>
                      <tr><td>First</td><td>Second</td></tr></table>]]></content:encoded>
                </item>
                <item><title>Gallery</title><wp:post_name>gallery</wp:post_name>
                  <wp:post_type>page</wp:post_type><wp:status>publish</wp:status>
                  <content:encoded><![CDATA[[gallery ids="1,2"]]]></content:encoded>
                </item>
                <item><title>Compact shortcode</title><wp:post_name>compact</wp:post_name>
                  <wp:post_type>page</wp:post_type><wp:status>publish</wp:status>
                  <content:encoded><![CDATA[[gallery/]]]></content:encoded>
                </item>
                <item><title>Multiline shortcode</title><wp:post_name>multiline</wp:post_name>
                  <wp:post_type>page</wp:post_type><wp:status>publish</wp:status>
                  <content:encoded><![CDATA[[gallery
                    ids="1,2" /]]]></content:encoded>
                </item>
              </channel>
            </rss>
            XML;
        $plan = WordPressAssessment::plan($export);
        self::assertSame(1, $plan['report']['draftsReady']);
        self::assertSame(3, $plan['report']['manualReview']);
        self::assertSame('wp-article', $plan['drafts'][0]['draft']->slug);
        self::assertSame([
            ['type' => 'paragraph', 'value' => 'A & B.'],
            ['type' => 'paragraph', 'value' => 'Readable link text'],
            ['type' => 'paragraph', 'value' => 'Comparison'],
            ['type' => 'paragraph', 'value' => 'One'],
            ['type' => 'paragraph', 'value' => 'Two'],
            ['type' => 'paragraph', 'value' => 'First'],
            ['type' => 'paragraph', 'value' => 'Second'],
        ], $plan['drafts'][0]['blocks']->items);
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
