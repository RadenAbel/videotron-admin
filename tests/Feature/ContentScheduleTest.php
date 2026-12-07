<?php

namespace Tests\Feature;

use App\Filament\Resources\VideoProcessors\VideoProcessorResource;
use App\Jobs\PublishVideotronContent;
use App\Models\User;
use App\Models\VideoProcessor;
use App\Models\VideotronContent;
use App\Services\Publishing\ContentPublisher;
use App\Services\Publishing\PlaylistManifest;
use App\Services\Publishing\PublishResult;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class ContentScheduleTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config(['videotron.timezone' => 'Asia/Jakarta']);
        // Senin, 5 Okt 2026 pukul 10:00 WIB
        Carbon::setTestNow(Carbon::parse('2026-10-05 10:00:00', 'Asia/Jakarta'));
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    // ---------- Logika jadwal ----------

    public function test_schedule_window_on_selected_days(): void
    {
        // Sen–Jum 08:00–17:00
        $days = [1, 2, 3, 4, 5];

        $this->assertTrue(VideotronContent::withinSchedule($days, '08:00:00', '17:00:00', 1, '08:00:00'));
        $this->assertTrue(VideotronContent::withinSchedule($days, '08:00:00', '17:00:00', 5, '16:59:59'));
        $this->assertFalse(VideotronContent::withinSchedule($days, '08:00:00', '17:00:00', 1, '17:00:00'));
        $this->assertFalse(VideotronContent::withinSchedule($days, '08:00:00', '17:00:00', 6, '10:00:00'));
    }

    public function test_schedule_window_crossing_midnight(): void
    {
        // Hanya Jumat, 22:00–02:00 → berlaku Jumat malam s.d. Sabtu dini hari.
        $this->assertTrue(VideotronContent::withinSchedule([5], '22:00:00', '02:00:00', 5, '23:30:00'));
        $this->assertTrue(VideotronContent::withinSchedule([5], '22:00:00', '02:00:00', 6, '01:59:00'));
        $this->assertFalse(VideotronContent::withinSchedule([5], '22:00:00', '02:00:00', 6, '23:00:00'));
        $this->assertFalse(VideotronContent::withinSchedule([5], '22:00:00', '02:00:00', 5, '01:00:00'));
    }

    public function test_empty_schedule_means_all_day_every_day(): void
    {
        $this->assertTrue(VideotronContent::withinSchedule(null, null, null, 0, '00:00:00'));
        $this->assertTrue(VideotronContent::withinSchedule([], null, null, 3, '23:59:59'));
    }

    public function test_playback_status(): void
    {
        $processor = VideoProcessor::factory()->create();
        $make = fn (array $attrs) => $processor->contents()->create(['type' => VideotronContent::TYPE_STREAM, 'stream_url' => 'https://e.com/x.m3u8'] + $attrs);

        $this->assertSame('playing', $make([])->playbackStatus());
        $this->assertSame('inactive', $make(['is_active' => false])->playbackStatus());
        $this->assertSame('upcoming', $make(['valid_from' => '2026-10-06'])->playbackStatus());
        $this->assertSame('expired', $make(['valid_until' => '2026-10-04'])->playbackStatus());
        $this->assertSame('playing', $make(['valid_from' => '2026-10-05', 'valid_until' => '2026-10-05'])->playbackStatus());
        $this->assertSame('off_schedule', $make(['schedules' => [['days' => [0, 6]]]])->playbackStatus());
        $this->assertSame('off_schedule', $make(['schedules' => [['start' => '18:00', 'end' => '22:00', 'days' => [1]]]])->playbackStatus());
        // Dua jam tayang: 06:00–08:00 dan 09:00–15:00 → pukul 10:00 masuk slot kedua.
        $this->assertSame('playing', $make(['schedules' => [
            ['start' => '06:00', 'end' => '08:00', 'days' => [1]],
            ['start' => '09:00', 'end' => '15:00', 'days' => [1]],
        ]])->playbackStatus());
    }

    public function test_multiple_slots_each_with_own_days(): void
    {
        $slots = [
            ['start' => '08:00:00', 'end' => '15:00:00', 'days' => [0, 1, 2, 3, 4, 5, 6]],
            ['start' => '16:00:00', 'end' => '21:00:00', 'days' => [1, 2, 3, 4, 5]],
        ];

        $this->assertTrue(VideotronContent::withinSlots($slots, 0, '09:00:00'));  // Minggu pagi
        $this->assertFalse(VideotronContent::withinSlots($slots, 0, '17:00:00')); // Minggu sore: slot 2 hanya Sen–Jum
        $this->assertTrue(VideotronContent::withinSlots($slots, 3, '17:00:00'));  // Rabu sore
        $this->assertFalse(VideotronContent::withinSlots($slots, 3, '15:30:00')); // jeda antar slot
        $this->assertTrue(VideotronContent::withinSlots(null, 3, '15:30:00'));    // tanpa jadwal
    }

    public function test_schedule_slots_are_normalized(): void
    {
        $processor = VideoProcessor::factory()->create();
        $make = fn (?array $schedules) => $processor->contents()->create([
            'type' => VideotronContent::TYPE_STREAM, 'stream_url' => 'https://e.com/x.m3u8', 'schedules' => $schedules,
        ])->refresh();

        $content = $make([
            'uuid-a' => ['start' => '08:00', 'end' => '15:00', 'days' => ['5', '1', '1']],
            'uuid-b' => ['start' => '16:00', 'end' => null, 'days' => []],
        ]);

        $this->assertSame([
            ['start' => '08:00:00', 'end' => '15:00:00', 'days' => [1, 5]],
            ['start' => '16:00:00', 'end' => null, 'days' => [0, 1, 2, 3, 4, 5, 6]],
        ], $content->schedules);
        $this->assertSame(['Sen, Jum · 08:00–15:00', 'Setiap hari · 16:00–24:00'], $content->scheduleLines());

        // Satu slot "setiap hari sepanjang hari" atau daftar kosong = tanpa jadwal.
        $this->assertNull($make([['start' => null, 'end' => null, 'days' => [0, 1, 2, 3, 4, 5, 6]]])->schedules);
        $this->assertNull($make([])->schedules);
    }

    public function test_apply_schedule_to_selected_contents(): void
    {
        $processor = VideoProcessor::factory()->create();
        $make = fn () => $processor->contents()->create(['type' => VideotronContent::TYPE_STREAM, 'stream_url' => 'https://e.com/x.m3u8']);
        [$a, $b, $c] = [$make(), $make(), $make()];

        $slots = [['start' => '08:00', 'end' => '15:00', 'days' => [1, 2, 3, 4, 5]]];
        $count = VideotronContent::applySchedules($processor->contents()->whereKey([$a->id, $c->id])->get(), $slots);

        $this->assertSame(2, $count);
        $this->assertSame(['Sen–Jum · 08:00–15:00'], $a->refresh()->scheduleLines());
        $this->assertSame([], $b->refresh()->scheduleLines());
        $this->assertSame(['Sen–Jum · 08:00–15:00'], $c->refresh()->scheduleLines());
    }

    public function test_contents_page_renders_with_schedule_column(): void
    {
        $processor = VideoProcessor::factory()->create();
        $processor->contents()->create([
            'type' => VideotronContent::TYPE_STREAM, 'stream_url' => 'https://e.com/x.m3u8', 'title' => 'Iklan pagi',
            'schedules' => [['start' => '08:00', 'end' => '15:00', 'days' => [1, 2, 3, 4, 5]]],
        ]);

        $this->actingAs(User::factory()->admin()->create())
            ->get(VideoProcessorResource::getUrl('contents', ['record' => $processor]))
            ->assertOk()
            ->assertSee('Page List')
            ->assertSee('Jadwal');
    }

    public function test_day_summary(): void
    {
        $this->assertSame('Sen–Jum', VideotronContent::describeDays([1, 2, 3, 4, 5]));
        $this->assertSame('Sab, Min', VideotronContent::describeDays([6, 0]));
    }

    public function test_manifest_only_contains_content_in_schedule(): void
    {
        $processor = VideoProcessor::factory()->create();
        $processor->contents()->create(['type' => VideotronContent::TYPE_STREAM, 'stream_url' => 'https://e.com/pagi.m3u8', 'schedules' => [['start' => '06:00', 'end' => '12:00']]]);
        $processor->contents()->create(['type' => VideotronContent::TYPE_STREAM, 'stream_url' => 'https://e.com/malam.m3u8', 'schedules' => [['start' => '18:00', 'end' => '23:00']]]);

        $items = PlaylistManifest::build($processor)->items;

        $this->assertCount(1, $items);
        $this->assertSame('https://e.com/pagi.m3u8', $items[0]['url']);
    }

    // ---------- Kirim ulang otomatis ----------

    public function test_successful_publish_stores_the_signature(): void
    {
        $processor = $this->publishedProcessor();

        $this->assertSame(PlaylistManifest::build($processor)->signature(), $processor->published_signature);
    }

    public function test_sync_does_nothing_while_playlist_is_unchanged(): void
    {
        $this->publishedProcessor();
        Queue::fake();

        $this->artisan('videotron:sync-schedules')->assertSuccessful();

        Queue::assertNothingPushed();
    }

    public function test_sync_republishes_when_schedule_changes_the_playlist(): void
    {
        $processor = $this->publishedProcessor();
        Queue::fake();

        // Pukul 12:00 konten pagi selesai, konten siang mulai.
        Carbon::setTestNow(Carbon::parse('2026-10-05 12:00:00', 'Asia/Jakarta'));

        $this->artisan('videotron:sync-schedules')->assertSuccessful();

        Queue::assertPushed(PublishVideotronContent::class, 1);
        $this->assertSame('queued', $processor->refresh()->publish_status);
    }

    public function test_sync_skips_failed_inactive_or_disabled(): void
    {
        $processor = $this->publishedProcessor();
        Carbon::setTestNow(Carbon::parse('2026-10-05 12:00:00', 'Asia/Jakarta'));
        Queue::fake();

        config(['videotron.publishing.auto_sync' => false]);
        $this->artisan('videotron:sync-schedules')->assertSuccessful();

        config(['videotron.publishing.auto_sync' => true]);
        $processor->forceFill(['publish_status' => PublishResult::FAILED])->saveQuietly();
        $this->artisan('videotron:sync-schedules')->assertSuccessful();

        $processor->forceFill(['publish_status' => PublishResult::SUCCESS, 'is_active' => false])->saveQuietly();
        $this->artisan('videotron:sync-schedules')->assertSuccessful();

        Queue::assertNothingPushed();
    }

    private function publishedProcessor(): VideoProcessor
    {
        $driver = new class implements ContentPublisher
        {
            public function publish(VideoProcessor $processor, PlaylistManifest $manifest): PublishResult
            {
                return PublishResult::success();
            }
        };

        $this->app->instance($driver::class, $driver);
        config(['videotron.publishing.drivers' => ['novastar' => $driver::class]]);

        $processor = VideoProcessor::factory()->create(['brand' => 'novastar']);
        $processor->contents()->create(['type' => VideotronContent::TYPE_STREAM, 'stream_url' => 'https://e.com/pagi.m3u8', 'schedules' => [['start' => '06:00', 'end' => '12:00']]]);
        $processor->contents()->create(['type' => VideotronContent::TYPE_STREAM, 'stream_url' => 'https://e.com/siang.m3u8', 'schedules' => [['start' => '12:00', 'end' => '18:00']]]);

        PublishVideotronContent::dispatchSync($processor);

        return $processor->refresh();
    }
}