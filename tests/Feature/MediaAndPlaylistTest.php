<?php

namespace Tests\Feature;

use App\Jobs\PublishVideotronContent;
use App\Models\MediaFile;
use App\Models\User;
use App\Models\VideoProcessor;
use App\Models\VideotronContent;
use App\Services\Publishing\ContentPublisher;
use App\Services\Publishing\PlaylistManifest;
use App\Services\Publishing\PublishResult;
use App\Services\Weather\BmkgWeatherService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class MediaAndPlaylistTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('local');
        config(['videotron.media.disk' => 'local']);
    }

    // ---------- Media library ----------

    public function test_image_metadata_is_read_from_the_stored_file(): void
    {
        $this->actingAs($admin = User::factory()->admin()->create());

        $media = MediaFile::create(['path' => $this->storeImage(), 'original_name' => 'Promo Lebaran.png']);

        $this->assertSame(MediaFile::TYPE_IMAGE, $media->type);
        $this->assertSame('image/png', $media->mime_type);
        $this->assertSame(320, $media->width);
        $this->assertSame(180, $media->height);
        $this->assertSame('Promo Lebaran', $media->name);
        $this->assertSame($admin->id, $media->uploaded_by);
        $this->assertNotNull($media->checksum);
    }

    public function test_missing_md5_of_older_media_is_filled_when_building_playlist(): void
    {
        $media = MediaFile::create(['path' => $this->storeImage(), 'original_name' => 'lama.png']);
        $media->forceFill(['md5' => null, 'checksum' => null])->saveQuietly();

        $processor = VideoProcessor::factory()->create();
        $processor->contents()->create(['type' => VideotronContent::TYPE_MEDIA, 'media_file_id' => $media->id]);

        $item = PlaylistManifest::build($processor)->items[0];

        $this->assertSame(md5_file(Storage::disk('local')->path($media->path)), $item['md5']);
        $this->assertTrue($item['file_exists']);
        $this->assertNotNull($media->refresh()->md5);
    }

    public function test_video_is_detected_from_file_content(): void
    {
        $media = MediaFile::create(['path' => $this->storeVideo()]);

        $this->assertSame(MediaFile::TYPE_VIDEO, $media->type);
        $this->assertSame('video/mp4', $media->mime_type);
    }

    public function test_disguised_file_is_rejected_and_removed(): void
    {
        Storage::disk('local')->put('media/evil.png', '<?php echo "hack";');

        try {
            MediaFile::create(['path' => 'media/evil.png']);
            $this->fail('File berbahaya seharusnya ditolak.');
        } catch (ValidationException) {
            Storage::disk('local')->assertMissing('media/evil.png');
        }

        $this->assertDatabaseCount('media_files', 0);
    }

    public function test_text_file_renamed_as_image_is_rejected(): void
    {
        Storage::disk('local')->put('media/notes.png', 'hanya teks biasa');

        $this->expectException(ValidationException::class);

        MediaFile::create(['path' => 'media/notes.png']);
    }

    public function test_deleting_media_removes_the_file_and_its_playlist_items(): void
    {
        $media = MediaFile::create(['path' => $path = $this->storeImage()]);
        $processor = VideoProcessor::factory()->create();
        $processor->contents()->create(['type' => VideotronContent::TYPE_MEDIA, 'media_file_id' => $media->id]);

        $media->delete();

        Storage::disk('local')->assertMissing($path);
        $this->assertDatabaseCount('videotron_contents', 0);
    }

    public function test_replacing_the_file_deletes_the_old_one(): void
    {
        $media = MediaFile::create(['path' => $old = $this->storeImage('a.png')]);

        $media->update(['path' => $new = $this->storeImage('b.png')]);

        Storage::disk('local')->assertMissing($old);
        Storage::disk('local')->assertExists($new);
    }

    // ---------- Playlist per videotron ----------

    public function test_new_items_are_appended_to_the_end_of_the_playlist(): void
    {
        $processor = VideoProcessor::factory()->create();

        $first = $processor->contents()->create(['type' => VideotronContent::TYPE_STREAM, 'stream_url' => 'https://example.com/a.m3u8']);
        $second = $processor->contents()->create(['type' => VideotronContent::TYPE_STREAM, 'stream_url' => 'https://example.com/b.m3u8']);

        $this->assertSame(1, $first->sort_order);
        $this->assertSame(2, $second->sort_order);
    }

    public function test_fields_unrelated_to_the_type_are_cleared(): void
    {
        $media = MediaFile::create(['path' => $this->storeImage()]);
        $processor = VideoProcessor::factory()->create();

        $item = $processor->contents()->create([
            'type' => VideotronContent::TYPE_STREAM,
            'stream_url' => 'https://example.com/live.m3u8',
            'media_file_id' => $media->id,
        ]);

        $this->assertNull($item->media_file_id);
    }

    public function test_playable_scope_respects_active_flag_and_validity_range(): void
    {
        $processor = VideoProcessor::factory()->create();
        $make = fn (array $attrs) => $processor->contents()->create(['type' => VideotronContent::TYPE_STREAM, 'stream_url' => 'https://e.com/x.m3u8'] + $attrs);

        $now = $make(['title' => 'sekarang', 'valid_from' => today()->subDay(), 'valid_until' => today()->addDay()]);
        $make(['title' => 'nonaktif', 'is_active' => false]);
        $make(['title' => 'nanti', 'valid_from' => today()->addDays(2)]);
        $make(['title' => 'lewat', 'valid_until' => today()->subDays(2)]);

        $this->assertSame([$now->id], $processor->contents()->playable()->pluck('id')->all());
    }

    // ---------- Cuaca BMKG ----------

    public function test_bmkg_forecast_is_fetched_and_cached(): void
    {
        Http::fake(['api.bmkg.go.id/*' => Http::response($this->bmkgPayload())]);

        $service = app(BmkgWeatherService::class);
        $forecast = $service->forecast('31.71.03.1001');
        $service->forecast('31.71.03.1001');

        $this->assertNotNull($forecast);
        $this->assertStringContainsString('Gambir', $forecast->location);
        Http::assertSentCount(1);
    }

    public function test_bmkg_failure_returns_null_without_throwing(): void
    {
        Http::fake(['api.bmkg.go.id/*' => Http::response('error', 500)]);

        $this->assertNull(app(BmkgWeatherService::class)->forecast('31.71.03.1001'));
    }

    public function test_invalid_region_code_never_calls_bmkg(): void
    {
        Http::fake();

        $this->assertNull(app(BmkgWeatherService::class)->forecast('31.71/../../etc'));
        Http::assertNothingSent();
    }

    // ---------- Pengiriman ke controller ----------

    public function test_brand_without_driver_is_marked_unsupported(): void
    {
        $processor = VideoProcessor::factory()->create(['brand' => 'novastar']);
        $processor->contents()->create(['type' => VideotronContent::TYPE_STREAM, 'stream_url' => 'https://e.com/live.m3u8']);

        PublishVideotronContent::dispatchSync($processor);

        $processor->refresh();
        $this->assertSame(PublishResult::UNSUPPORTED, $processor->publish_status);
        $this->assertNotNull($processor->publish_error);
        $this->assertNull($processor->published_at);
    }

    public function test_empty_playlist_is_not_sent(): void
    {
        $processor = VideoProcessor::factory()->create();

        PublishVideotronContent::dispatchSync($processor);

        $this->assertSame(PublishResult::FAILED, $processor->refresh()->publish_status);
    }

    public function test_registered_driver_receives_the_manifest(): void
    {
        $driver = new class implements ContentPublisher
        {
            public ?PlaylistManifest $received = null;

            public function publish(VideoProcessor $processor, PlaylistManifest $manifest): PublishResult
            {
                $this->received = $manifest;

                return PublishResult::success();
            }
        };

        $this->app->instance($driver::class, $driver);
        config(['videotron.publishing.drivers' => ['novastar' => $driver::class]]);

        $processor = VideoProcessor::factory()->create(['brand' => 'novastar']);
        $processor->contents()->create(['type' => VideotronContent::TYPE_STREAM, 'stream_url' => 'https://e.com/live.m3u8']);

        PublishVideotronContent::dispatchSync($processor);

        $this->assertSame(PublishResult::SUCCESS, $processor->refresh()->publish_status);
        $this->assertNotNull($processor->published_at);
        $this->assertSame('https://e.com/live.m3u8', $driver->received->items[0]['url']);
    }

    // ---------- Helper ----------

    private function storeImage(string $name = 'img.png'): string
    {
        return Storage::disk('local')->putFileAs('media', UploadedFile::fake()->image($name, 320, 180), uniqid().'-'.$name);
    }

    private function storeVideo(): string
    {
        $bytes = "\x00\x00\x00\x18ftypmp42\x00\x00\x00\x00mp42isom".str_repeat("\x00", 64);
        Storage::disk('local')->put($path = 'media/'.uniqid().'.mp4', $bytes);

        return $path;
    }

    private function bmkgPayload(): array
    {
        $item = fn (string $at, string $desc) => [
            'local_datetime' => $at, 'weather_desc' => $desc, 't' => 30, 'hu' => 70,
            'ws' => 8, 'wd' => 'SE', 'vs_text' => '> 10 km', 'image' => 'https://api-apps.bmkg.go.id/icon.svg',
        ];

        return [
            'lokasi' => ['desa' => 'Gambir', 'kecamatan' => 'Gambir', 'kotkab' => 'Kota Adm. Jakarta Pusat', 'timezone' => 'Asia/Jakarta'],
            'data' => [[
                'cuaca' => [[$item(now()->subHour()->format('Y-m-d H:00:00'), 'Cerah'), $item(now()->addHours(2)->format('Y-m-d H:00:00'), 'Berawan')]],
            ]],
        ];
    }
}