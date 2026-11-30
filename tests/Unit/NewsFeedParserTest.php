<?php

namespace Tests\Unit;

use App\Support\NewsFeeds\FeedFailure;
use App\Support\NewsFeeds\FeedParser;
use App\Support\NewsFeeds\FeedTransport;
use PHPUnit\Framework\TestCase;

class NewsFeedParserTest extends TestCase
{
    public function test_an_empty_successful_response_counts_as_a_feed_failure(): void
    {
        $this->expectException(FeedFailure::class);
        (new FeedParser)->candidates('', 'https://example.test/feed');
    }

    public function test_a_feed_cannot_define_a_document_type(): void
    {
        $this->expectException(FeedFailure::class);
        $this->expectExceptionMessage('doctype');
        (new FeedParser)->candidates('<!DOCTYPE rss><rss><channel/></rss>', 'https://example.test/feed');
    }

    public function test_known_non_feed_xml_is_rejected(): void
    {
        $this->expectException(FeedFailure::class);
        $this->expectExceptionMessage('not an RSS');
        (new FeedParser)->candidates('<html><body>Service unavailable</body></html>', 'https://example.test/feed');
    }

    public function test_explicit_legacy_encoding_is_decoded_without_enabling_external_entities(): void
    {
        $xml = '<?xml version="1.0" encoding="ISO-8859-1"?><rss><channel><item><title>Café Manitoba</title><link>https://example.test/local</link></item></channel></rss>';
        $items = (new FeedParser)->candidates(mb_convert_encoding($xml, 'ISO-8859-1', 'UTF-8'), 'https://example.test/feed');
        $this->assertSame('Café Manitoba', $items[0]['title']);
        $this->expectException(FeedFailure::class);
        (new FeedParser)->candidates('<?xml version="1.0" encoding="ISO-8859-1"?><!DOCTYPE rss><rss><channel/></rss>', 'https://example.test/feed');
    }

    public function test_a_valid_empty_feed_is_distinguished_from_unusable_entries(): void
    {
        $parser = new FeedParser;
        $this->assertSame([], $parser->candidates('<rss><channel/></rss>', 'https://example.test/feed'));
        $this->expectException(FeedFailure::class);
        $this->expectExceptionMessage('no usable same-host HTTPS links and titles');
        $parser->candidates('<rss><channel><item><title>Other publisher</title><link>https://other.test/story</link></item></channel></rss>', 'https://example.test/feed');
    }

    public function test_windows_1252_and_utf8_bom_are_decoded(): void
    {
        $parser = new FeedParser;
        $xml = '<?xml version="1.0" encoding="windows-1252"?><rss><channel><item><title>Manitoba’s café</title><link>https://example.test/local</link></item></channel></rss>';
        $items = $parser->candidates(mb_convert_encoding($xml, 'Windows-1252', 'UTF-8'), 'https://example.test/feed');
        $this->assertSame('Manitoba’s café', $items[0]['title']);
        $utf8 = str_replace('windows-1252', 'UTF-8', $xml);
        $this->assertSame($items, $parser->candidates("\xEF\xBB\xBF".$utf8, 'https://example.test/feed'));
    }

    public function test_direct_address_urls_are_rejected_before_fetch(): void
    {
        $this->expectException(FeedFailure::class);
        $this->expectExceptionMessage('Invalid HTTPS feed URL');
        (new FeedTransport)->fetch('https://127.0.0.1/feed');
    }

    public function test_a_poll_only_takes_the_first_hundred_entries(): void
    {
        $items = array_map(fn ($i) => "<item><title>Title $i</title><link>https://example.test/$i</link></item>", range(1, 101));
        $result = (new FeedParser)->candidates('<rss><channel>'.implode($items).'</channel></rss>', 'https://example.test/feed');

        $this->assertCount(100, $result);
        $this->assertSame('https://example.test/100', $result[99]['source_url']);
    }
}
