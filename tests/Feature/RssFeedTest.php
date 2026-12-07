<?php

namespace Tests\Feature;

use App\Models\VideoProcessor;
use App\Models\VideotronContent;
use App\Services\Publishing\Drivers\VnnoxPublisher;
use App\Services\Publishing\PlaylistManifest;
use App\Services\Rss\RssFeedService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class RssFeedTest extends TestCase
{
    use RefreshDatabase;

    private const FEED = '<?xml version="1.0"?><rss version="2.0"><channel><title>Berita</title>'
        .'<item><title><![CDATA[Banjir <b>surut</b> &amp; jalan dibuka]]></title><pubDate>Sun, 04 Oct 2026 10:00:00 +0700</pubDate></item>'
        .'<item><title>HUT TNI ke-81 meriah</title></item>'
        .'<item><title>Harga cabai turun</title></item>'
        .'</channel></rss>';

    protected function setUp(): void
    {
        parent::setUp();

        // DNS palsu: news.test publik, intranet.test mengarah ke IP privat.
        RssFeedService::$resolveUsing = fn (string $host): array => [
            'news.test' => ['93.184.216.34'],
            'intranet.test' => ['10.101.1.20'],
        ][$host] ?? [];

        Cache::flush();
    }

    protected function tearDown(): void
    {
        RssFeedService::$resolveUsing = null;

        parent::tearDown();
    }

    public function test_headlines_are_read_and_cleaned(): void
    {
        Http::fake(['https://news.test/rss' => Http::response(self::FEED, 200, ['Content-Type' => 'application/rss+xml'])]);

        $feed = app(RssFeedService::class)->fetch('https://news.test/rss', 2);

        $this->assertTrue($feed['ok']);
        $this->assertSame('Berita', $feed['title']);
        $this->assertSame(['Banjir surut & jalan dibuka', 'HUT TNI ke-81 meriah'], array_column($feed['items'], 'title'));
    }

    public function test_feed_is_cached(): void
    {
        Http::fake(['https://news.test/rss' => Http::response(self::FEED)]);

        app(RssFeedService::class)->fetch('https://news.test/rss');
        app(RssFeedService::class)->fetch('https://news.test/rss');

        Http::assertSentCount(1);
    }

    public function test_internal_and_invalid_addresses_are_rejected_without_request(): void
    {
        Http::fake();

        foreach ([
            'http://intranet.test/rss',
            'http://127.0.0.1/rss',
            'http://169.254.169.254/latest/meta-data',
            'http://localhost/rss',
            'ftp://news.test/rss',
            'https://news.test:8443/rss',
            'https://user:pass@news.test/rss',
        ] as $url) {
            $this->assertFalse(app(RssFeedService::class)->fetch($url)['ok'], $url);
        }

        Http::assertNothingSent();
    }

    public function test_redirects_and_non_feeds_are_rejected(): void
    {
        Http::fake([
            'https://news.test/pindah' => Http::response('', 302, ['Location' => 'http://127.0.0.1/']),
            'https://news.test/html' => Http::response('<html><body>bukan feed</body></html>'),
            'https://news.test/xxe' => Http::response('<?xml version="1.0"?><!DOCTYPE r [<!ENTITY x SYSTEM "file:///etc/passwd">]><rss><channel><item><title>&x;</title></item></channel></rss>'),
        ]);

        $service = app(RssFeedService::class);

        $this->assertStringContainsString('mengalihkan', $service->fetch('https://news.test/pindah')['message']);
        $this->assertFalse($service->fetch('https://news.test/html')['ok']);
        $this->assertFalse($service->fetch('https://news.test/xxe')['ok']);
    }

    public function test_rss_widget_is_sent_to_vnnox_as_scrolling_text(): void
    {
        Http::fake(['https://news.test/rss' => Http::response(self::FEED)]);

        $processor = VideoProcessor::factory()->create(['screen_width' => 1920, 'screen_height' => 960]);
        $processor->contents()->create(['type' => VideotronContent::TYPE_LAYOUT, 'title' => 'Berita', 'duration_seconds' => 30, 'widgets' => [[
            'type' => 'rss', 'x' => 0, 'y' => 816, 'w' => 1920, 'h' => 144,
            'rss' => ['url' => 'https://news.test/rss', 'max_items' => 2, 'separator' => '|', 'speed' => 4],
        ]]]);

        $item = PlaylistManifest::build($processor)->items[0];
        $this->assertSame(['Banjir surut & jalan dibuka', 'HUT TNI ke-81 meriah'], $item['widgets'][0]['headlines']);

        $skipped = [];
        $widget = VnnoxPublisher::layoutPages($item, $skipped)[0]['widgets'][0];

        $this->assertSame('ARCH_TEXT', $widget['type']);
        $this->assertSame('SCROLL', $widget['displayType']);
        $this->assertSame(4, $widget['scrollAttribute']['speed']);
        $this->assertSame('Banjir surut & jalan dibuka   |   HUT TNI ke-81 meriah', $widget['lines'][0]['textAttributes'][0]['content']);
        $this->assertSame(30_000, $widget['duration']);
    }

    public function test_rss_widget_without_headlines_is_skipped_with_note(): void
    {
        $processor = VideoProcessor::factory()->create();
        $processor->contents()->create(['type' => VideotronContent::TYPE_LAYOUT, 'title' => 'Berita', 'widgets' => [[
            'type' => 'rss', 'rss' => ['url' => 'http://intranet.test/rss'],
        ]]]);

        $skipped = [];
        $pages = VnnoxPublisher::layoutPages(PlaylistManifest::build($processor)->items[0], $skipped);

        $this->assertSame([], $pages);
        $this->assertStringContainsString('RSS dilewati', $skipped[0]);
    }

    public function test_rss_props_are_sanitized(): void
    {
        $props = VideotronContent::normalizeRssProps(['url' => 'javascript:alert(1)', 'max_items' => 999, 'separator' => '', 'speed' => 0]);

        $this->assertSame('', $props['url']);
        $this->assertSame(30, $props['max_items']);
        $this->assertSame('•', $props['separator']);
        $this->assertSame(1, $props['speed']);
    }
}