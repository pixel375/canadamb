<?php

namespace Tests\Feature;

use App\Models\Location;
use App\Models\NewsArticle;
use App\Models\NewsSource;
use App\Support\News;
use App\Support\NewsDraftPacket;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class NewsDraftPacketTest extends TestCase
{
    use RefreshDatabase;

    protected $seed = true;

    public function test_daily_packet_is_read_only_and_rejects_stale_unsafe_or_duplicate_candidates(): void
    {
        $this->freezeSecond();
        $day = now('America/Winnipeg')->subDay()->toDateString();
        $brandon = Location::where('slug', 'brandon')->sole()->id;
        $winnipeg = Location::where('slug', 'winnipeg')->sole()->id;
        $source = NewsSource::create(['name' => 'Fixture', 'url' => 'https://source.example.test/', 'coverage_location_id' => $brandon, 'reuse' => 'summary-permitted', 'enabled' => true]);
        $item = ['source_id' => $source->id, 'source_version' => $source->configurationVersion(), 'external_key' => 'a', 'source_url' => 'https://source.example.test/a', 'source_date' => $day, 'location_id' => $brandon, 'title' => 'Fixture notice', 'body' => 'An original summary of a Manitoba notice.', 'category' => 'municipal'];
        $monitor = app(NewsDraftPacket::class);
        $packet = ['date' => $day, 'items' => [
            $item,
            $item,
            array_replace($item, ['external_key' => 'b', 'source_url' => 'https://other.example.test/b']),
            array_replace($item, ['external_key' => 'c', 'source_url' => 'https://source.example.test/c', 'category' => 'safety']),
            array_replace($item, ['external_key' => 'd', 'source_url' => 'https://source.example.test/d', 'location_id' => $winnipeg]),
            array_replace($item, ['external_key' => 'e', 'source_url' => 'https://source.example.test/e', 'source_version' => str_repeat('0', 64)]),
        ]];
        $this->assertSame(['eligible_for_editorial_review' => 1, 'rejected' => 5], $monitor->inspect($packet));
        $this->assertSame(0, NewsArticle::count());
        $draft = $item;
        unset($draft['source_version']);
        app(News::class)->intake($draft);
        $this->assertSame(['eligible_for_editorial_review' => 0, 'rejected' => 1], $monitor->inspect(['date' => $day, 'items' => [$item]]));
        $this->assertSame(1, NewsArticle::count());
        $source->update(['reuse' => 'link-only']);
        $this->assertSame(['eligible_for_editorial_review' => 0, 'rejected' => 1], $monitor->inspect(['date' => $day, 'items' => [$item]]));
        $this->expectException(ValidationException::class);
        $monitor->inspect(['date' => '2000-01-01', 'items' => []]);
    }
}
