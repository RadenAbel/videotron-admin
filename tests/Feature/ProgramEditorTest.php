<?php

namespace Tests\Feature;

use App\Filament\Resources\VideoProcessors\Pages\ManageVideoProcessorContents;
use App\Filament\Resources\VideoProcessors\VideoProcessorResource;
use App\Models\MediaFile;
use App\Models\User;
use App\Models\VideoProcessor;
use App\Models\VideotronContent;
use App\Services\Publishing\Drivers\VnnoxPublisher;
use App\Services\Publishing\PlaylistManifest;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\TestCase;

class ProgramEditorTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('local');
        Storage::disk('local')->buildTemporaryUrlsUsing(fn (string $path): string => 'https://files.test/'.$path);
        config(['videotron.media.disk' => 'local']);

        Filament::setCurrentPanel(Filament::getPanel('admin'));
    }

    // ---------- Model ----------

    public function test_widgets_are_normalized(): void
    {
        $widgets = VideotronContent::normalizeWidgets([
            'a' => ['id' => 'abc', 'type' => 'image', 'x' => '10.6', 'y' => -5, 'w' => 300, 'h' => 200, 'z' => 3, 'items' => [
                ['media_file_id' => '7', 'duration' => '0'],
                ['media_file_id' => 0],
                ['media_file_id' => 8, 'duration' => 15],
            ]],
            ['type' => 'hdmi_in', 'items' => []],         // tipe tidak dikenal dibuang
            ['id' => '<script>', 'type' => 'video'],      // id tidak aman diganti
        ]);

        $this->assertCount(2, $widgets);
        $this->assertSame(['id' => 'abc', 'type' => 'image', 'x' => 11, 'y' => 0, 'w' => 300, 'h' => 200, 'z' => 3, 'items' => [
            ['media_file_id' => 7, 'duration' => null],
            ['media_file_id' => 8, 'duration' => 15],
        ]], $widgets[0]);
        $this->assertNotSame('<script>', $widgets[1]['id']);
        $this->assertSame([], $widgets[1]['items']);
    }

    public function test_page_duration_is_the_longest_widget(): void
    {
        $processor = VideoProcessor::factory()->create();
        [$a, $b] = [$this->image('a.png'), $this->image('b.png')];

        $page = $processor->contents()->create(['type' => VideotronContent::TYPE_LAYOUT, 'widgets' => [
            ['type' => 'image', 'w' => 960, 'h' => 1080, 'items' => [['media_file_id' => $a->id, 'duration' => 5], ['media_file_id' => $b->id]]], // 5 + 10
            ['type' => 'image', 'x' => 960, 'w' => 960, 'h' => 1080, 'items' => [['media_file_id' => $b->id, 'duration' => 12]]],
        ]]);

        $this->assertSame(15, $page->effectiveDuration());
        $this->assertSame([$a->id, $b->id], $page->widgetMediaIds());
    }

    public function test_deleting_media_removes_it_from_widgets(): void
    {
        $processor = VideoProcessor::factory()->create();
        [$a, $b] = [$this->image('a.png'), $this->image('b.png')];
        $page = $processor->contents()->create(['type' => VideotronContent::TYPE_LAYOUT, 'widgets' => [
            ['type' => 'image', 'items' => [['media_file_id' => $a->id], ['media_file_id' => $b->id]]],
        ]]);

        $a->delete();

        $this->assertSame([$b->id], $page->refresh()->widgetMediaIds());
    }

    // ---------- Pengiriman ----------

    public function test_manifest_contains_layout_widgets(): void
    {
        $processor = VideoProcessor::factory()->create(['screen_width' => 1920, 'screen_height' => 960]);
        $image = $this->image('promo.png');

        $processor->contents()->create(['type' => VideotronContent::TYPE_LAYOUT, 'title' => 'HUT TNI', 'repeat_count' => 4, 'widgets' => [
            ['type' => 'image', 'x' => 0, 'y' => 0, 'w' => 0, 'h' => 0, 'items' => [['media_file_id' => $image->id, 'duration' => 10]]],
        ]]);
        $processor->contents()->create(['type' => VideotronContent::TYPE_LAYOUT, 'widgets' => []]); // page kosong tidak dikirim

        $items = PlaylistManifest::build($processor)->items;

        $this->assertCount(1, $items);
        $this->assertSame(['w' => 1920, 'h' => 960], $items[0]['canvas']);
        $this->assertSame(4, $items[0]['repeat_count']);
        $this->assertSame([0, 0, 1920, 960], [$items[0]['widgets'][0]['x'], $items[0]['widgets'][0]['y'], $items[0]['widgets'][0]['w'], $items[0]['widgets'][0]['h']]);
        $this->assertSame('https://files.test/'.$image->path, $items[0]['widgets'][0]['items'][0]['url']);
    }

    public function test_vnnox_pages_from_multi_widget_layout(): void
    {
        $file = fn (string $name, int $seconds, string $type = 'image') => [
            'title' => $name, 'media_type' => $type, 'size' => 100, 'md5' => md5($name),
            'duration_seconds' => $seconds, 'url' => "https://files.test/{$name}", 'file_exists' => true,
        ];

        $skipped = [];
        $pages = VnnoxPublisher::layoutPages([
            'title' => 'Promo',
            'repeat_count' => 2,
            'canvas' => ['w' => 1920, 'h' => 960],
            'widgets' => [
                ['z' => 1, 'x' => 0, 'y' => 0, 'w' => 1440, 'h' => 960, 'items' => [$file('a.png', 10), $file('b.png', 5)]],
                ['z' => 2, 'x' => 1440, 'y' => 0, 'w' => 480, 'h' => 480, 'items' => [$file('v.mp4', 30, 'video')]],
            ],
        ], $skipped);

        // 2 langkah (widget pertama punya 2 file) × diulang 2 kali
        $this->assertCount(4, $pages);
        $this->assertSame('Promo 1', $pages[0]['name']);
        $this->assertSame(30_000, $pages[0]['widgets'][0]['duration']);
        $this->assertSame('https://files.test/b.png', $pages[1]['widgets'][0]['url']);
        $this->assertSame('VIDEO', $pages[1]['widgets'][1]['type']);
        $this->assertSame(['x' => '75%', 'y' => '0%', 'width' => '25%', 'height' => '50%'], $pages[0]['widgets'][1]['layout']);
        $this->assertSame([], $skipped);
    }

    public function test_single_step_layout_uses_repeat_count(): void
    {
        $skipped = [];
        $pages = VnnoxPublisher::layoutPages([
            'title' => 'HUT TNI',
            'repeat_count' => 4,
            'canvas' => ['w' => 1920, 'h' => 960],
            'widgets' => [['z' => 1, 'x' => 0, 'y' => 0, 'w' => 1920, 'h' => 960, 'items' => [
                ['title' => 'x', 'media_type' => 'image', 'size' => 1, 'md5' => 'm', 'duration_seconds' => 10, 'url' => 'https://files.test/x', 'file_exists' => true],
                ['title' => 'rusak', 'media_type' => 'image', 'size' => 1, 'md5' => null, 'duration_seconds' => 10, 'url' => 'https://files.test/y', 'file_exists' => true],
            ]]],
        ], $skipped);

        $this->assertCount(1, $pages);
        $this->assertSame(4, $pages[0]['repeatCount']);
        $this->assertSame(['x' => '0%', 'y' => '0%', 'width' => '100%', 'height' => '100%'], $pages[0]['widgets'][0]['layout']);
        $this->assertCount(1, $skipped);
    }

    // ---------- Teks & jam ----------

    public function test_text_and_clock_props_are_sanitized(): void
    {
        $widgets = VideotronContent::normalizeWidgets([
            ['type' => 'text', 'items' => [['media_file_id' => 5]], 'text' => [
                'content' => "Halo\r\nDunia\x07", 'font_size' => 5000, 'color' => '#FF0000',
                'background' => 'red', 'align' => 'tengah', 'mode' => 'static', 'speed' => 99,
            ]],
            ['type' => 'clock', 'clock' => ['format' => 'jam-aneh', 'color' => '#00ff00']],
        ]);

        $this->assertSame([], $widgets[0]['items']);
        $this->assertSame([
            'content' => "Halo\nDunia", 'font_size' => 1000, 'color' => '#ff0000', 'background' => null,
            'bold' => false, 'align' => 'center', 'mode' => 'static', 'speed' => 10,
        ], $widgets[0]['text']);
        $this->assertSame('time', $widgets[1]['clock']['format']);
        $this->assertSame('#00ff00', $widgets[1]['clock']['color']);
    }

    public function test_page_with_only_text_uses_page_duration(): void
    {
        $processor = VideoProcessor::factory()->create();
        $page = $processor->contents()->create([
            'type' => VideotronContent::TYPE_LAYOUT,
            'duration_seconds' => 25,
            'widgets' => [['type' => 'text', 'text' => ['content' => 'Selamat datang']]],
        ]);

        $this->assertSame(25, $page->effectiveDuration());

        $item = PlaylistManifest::build($processor)->items[0];
        $this->assertSame(25, $item['duration_seconds']);
        $this->assertSame('Selamat datang', $item['widgets'][0]['text']['content']);
    }

    public function test_vnnox_text_and_clock_widgets(): void
    {
        $skipped = [];
        $pages = VnnoxPublisher::layoutPages([
            'title' => 'Info',
            'repeat_count' => 1,
            'duration_seconds' => 15,
            'canvas' => ['w' => 1920, 'h' => 960],
            'widgets' => [
                ['z' => 2, 'type' => 'clock', 'x' => 1440, 'y' => 0, 'w' => 480, 'h' => 144, 'timezone' => 'Asia/Jakarta',
                    'clock' => VideotronContent::normalizeClockProps(['format' => 'time_short'])],
                ['z' => 3, 'type' => 'text', 'x' => 0, 'y' => 816, 'w' => 1920, 'h' => 144,
                    'text' => VideotronContent::normalizeTextProps(['content' => "Baris 1\nBaris 2", 'mode' => 'scroll'])],
            ],
        ], $skipped);

        $this->assertCount(1, $pages);
        [$clock, $text] = $pages[0]['widgets'];

        $this->assertSame('DRAWN_DIGITAL_CLOCK', $clock['type']);
        $this->assertSame('$HH:$mm', $clock['regular']);
        $this->assertSame('GMT+07:00', $clock['gmt']);
        $this->assertSame(['x' => '75%', 'y' => '0%', 'width' => '25%', 'height' => '15%'], $clock['layout']);

        $this->assertSame('ARCH_TEXT', $text['type']);
        $this->assertSame('SCROLL', $text['displayType']);
        $this->assertSame(15_000, $text['duration']);
        $this->assertSame('MARQUEE_LEFT', $text['scrollAttribute']['animation']);
        $this->assertSame('Baris 1   Baris 2', $text['lines'][0]['textAttributes'][0]['content']);
    }

    public function test_analog_clock_is_skipped_for_vnnox_with_note(): void
    {
        $skipped = [];
        $pages = VnnoxPublisher::layoutPages([
            'title' => 'Info',
            'duration_seconds' => 10,
            'canvas' => ['w' => 1920, 'h' => 960],
            'widgets' => [
                ['z' => 1, 'type' => 'clock', 'x' => 0, 'y' => 0, 'w' => 480, 'h' => 480, 'timezone' => 'Asia/Jakarta',
                    'clock' => VideotronContent::normalizeClockProps(['style' => 'analog'])],
                ['z' => 2, 'type' => 'text', 'x' => 0, 'y' => 816, 'w' => 1920, 'h' => 144,
                    'text' => VideotronContent::normalizeTextProps(['content' => 'Halo'])],
            ],
        ], $skipped);

        $this->assertSame(['ARCH_TEXT'], array_column($pages[0]['widgets'], 'type'));
        $this->assertStringContainsString('jam analog', $skipped[0]);
        $this->assertSame('digital', VideotronContent::normalizeClockProps(['style' => 'kukuruyuk'])['style']);
    }

    public function test_weather_props_keep_at_least_one_item(): void
    {
        $props = VideotronContent::normalizeWeatherProps([
            'show_condition' => false, 'show_temp' => false, 'show_humidity' => false, 'show_wind' => false, 'color' => 'biru',
        ]);

        $this->assertTrue($props['show_temp']);
        $this->assertSame('#ffffff', $props['color']);
    }

    public function test_vnnox_weather_widget_uses_bmkg_place(): void
    {
        $skipped = [];
        $weather = ['z' => 1, 'type' => 'weather', 'x' => 0, 'y' => 0, 'w' => 576, 'h' => 144,
            'weather' => VideotronContent::normalizeWeatherProps(['show_humidity' => true, 'one_line' => false])];

        $pages = VnnoxPublisher::layoutPages([
            'title' => 'Cuaca',
            'duration_seconds' => 20,
            'canvas' => ['w' => 1920, 'h' => 960],
            'widgets' => [$weather + ['place' => ['address' => 'Gambir, Jakarta Pusat', 'latitude' => -6.17, 'longitude' => 106.82]]],
        ], $skipped);

        $widget = $pages[0]['widgets'][0];
        $this->assertSame('WEATHER', $widget['type']);
        $this->assertSame('Gambir, Jakarta Pusat', $widget['address']);
        $this->assertSame([-6.17, 106.82], [$widget['latitude'], $widget['longitude']]);
        $this->assertSame(20_000, $widget['duration']);
        $this->assertTrue($widget['humidEnable']);
        $this->assertFalse($widget['windEnable']);
        $this->assertFalse($widget['isShowInOneLine']);
        $this->assertSame(['x' => '0%', 'y' => '0%', 'width' => '30%', 'height' => '15%'], $widget['layout']);

        // Tanpa lokasi (kode wilayah BMKG kosong): dilewati dengan catatan.
        $skipped = [];
        $pages = VnnoxPublisher::layoutPages([
            'title' => 'Cuaca',
            'canvas' => ['w' => 1920, 'h' => 960],
            'widgets' => [$weather + ['place' => null]],
        ], $skipped);

        $this->assertSame([], $pages);
        $this->assertStringContainsString('kode wilayah BMKG', $skipped[0]);
    }

    public function test_timer_text_counts_down_in_videotron_timezone(): void
    {
        config(['videotron.timezone' => 'Asia/Jakarta']);
        $timer = VideotronContent::normalizeTimerProps([
            'target' => '2026-10-05 08:00', 'before' => 'Menuju HUT TNI', 'after' => 'lagi', 'finished' => 'Dirgahayu TNI!',
        ]);

        $this->assertSame('2026-10-05T08:00', $timer['target']);

        $at = fn (string $wib) => \Illuminate\Support\Carbon::parse($wib, 'Asia/Jakarta');

        $this->assertSame('Menuju HUT TNI 3 hari lagi', VideotronContent::timerText($timer, $at('2026-10-02 23:30')));
        $this->assertSame('Dirgahayu TNI!', VideotronContent::timerText($timer, $at('2026-10-05 07:30')));

        $timer['unit'] = 'days_hours';
        $this->assertSame('Menuju HUT TNI 2 hari 8 jam lagi', VideotronContent::timerText($timer, $at('2026-10-02 23:30')));
        $this->assertSame('Menuju HUT TNI kurang dari 1 jam lagi', VideotronContent::timerText($timer, $at('2026-10-05 07:30')));
        $this->assertSame('Dirgahayu TNI!', VideotronContent::timerText($timer, $at('2026-10-05 08:00')));

        $this->assertNull(VideotronContent::normalizeTimerProps(['target' => '2026-02-30T08:00'])['target']);
        $this->assertNull(VideotronContent::timerText(VideotronContent::normalizeTimerProps([])));
    }

    public function test_timer_is_sent_as_static_text_and_skipped_when_empty(): void
    {
        $skipped = [];
        $base = ['z' => 1, 'type' => 'timer', 'x' => 0, 'y' => 0, 'w' => 1920, 'h' => 160,
            'timer' => VideotronContent::normalizeTimerProps(['target' => '2026-10-05T08:00', 'align' => 'left'])];

        $pages = VnnoxPublisher::layoutPages([
            'title' => 'HUT', 'duration_seconds' => 10, 'canvas' => ['w' => 1920, 'h' => 960],
            'widgets' => [$base + ['timer_text' => 'Menuju acara 3 hari lagi']],
        ], $skipped);

        $widget = $pages[0]['widgets'][0];
        $this->assertSame('ARCH_TEXT', $widget['type']);
        $this->assertSame('STATIC', $widget['displayType']);
        $this->assertSame('LEFT', $widget['horizontalAlignment']);
        $this->assertSame('Menuju acara 3 hari lagi', $widget['lines'][0]['textAttributes'][0]['content']);

        $skipped = [];
        VnnoxPublisher::layoutPages([
            'title' => 'HUT', 'canvas' => ['w' => 1920, 'h' => 960],
            'widgets' => [$base + ['timer_text' => null]],
        ], $skipped);
        $this->assertStringContainsString('timer dilewati', $skipped[0]);
    }

    // ---------- Mixed media, colorful, lingkungan, tabel, dokumen, stream, web ----------

    public function test_mixed_widget_accepts_images_and_videos(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $processor = VideoProcessor::factory()->create();
        $image = $this->image('a.png');
        $video = $this->video();
        $page = $processor->contents()->create(['type' => VideotronContent::TYPE_LAYOUT, 'widgets' => []]);

        Livewire::test(ManageVideoProcessorContents::class, ['record' => $processor->getRouteKey()])
            ->call('savePages', [[
                'id' => $page->id,
                'widgets' => [
                    ['id' => 'm', 'type' => 'mixed', 'items' => [['media_file_id' => $image->id], ['media_file_id' => $video->id]]],
                    ['id' => 't', 'type' => 'table', 'items' => [['media_file_id' => $image->id], ['media_file_id' => $video->id]]],
                ],
            ]]);

        $widgets = $page->refresh()->widgets;
        $this->assertSame([$image->id, $video->id], array_column($widgets[0]['items'], 'media_file_id'));
        $this->assertSame([$image->id], array_column($widgets[1]['items'], 'media_file_id')); // tabel hanya gambar
    }

    public function test_new_widget_props_are_sanitized(): void
    {
        $colorful = VideotronContent::normalizeColorfulProps(['segments' => [
            ['text' => 'Halo', 'color' => '#FF0000', 'bold' => 1],
            ['text' => '', 'color' => '#00ff00'],
            'bukan-array',
        ]]);
        $this->assertSame([['text' => 'Halo', 'color' => '#ff0000', 'bold' => true, 'background' => null]], $colorful['segments']);

        $env = VideotronContent::normalizeEnvironmentProps(['sensors' => ['noise', 'hack', 'temperature'], 'refresh_minutes' => 0]);
        $this->assertSame(['temperature', 'noise'], $env['sensors']);
        $this->assertSame(1, $env['refresh_minutes']);

        $table = VideotronContent::normalizeTableProps(['rows' => [['a', 'b', 'c'], ['d']], 'render_key' => '<x>']);
        $this->assertSame([['a', 'b', 'c'], ['d', '', '']], $table['rows']);
        $this->assertNull($table['render_key']);

        $widgets = VideotronContent::normalizeWidgets([
            ['type' => 'stream', 'stream' => ['url' => 'javascript:alert(1)']],
            ['type' => 'webpage', 'webpage' => ['url' => 'https://contoh.go.id', 'refresh_minutes' => 99999]],
        ]);
        $this->assertSame('', $widgets[0]['stream']['url']);
        $this->assertSame(['url' => 'https://contoh.go.id', 'refresh_minutes' => 1440], $widgets[1]['webpage']);
    }

    public function test_vnnox_colorful_environment_and_unsupported_widgets(): void
    {
        $skipped = [];
        $pages = VnnoxPublisher::layoutPages([
            'title' => 'P',
            'duration_seconds' => 15,
            'canvas' => ['w' => 1920, 'h' => 960],
            'widgets' => [
                ['z' => 1, 'type' => 'environment', 'x' => 0, 'y' => 0, 'w' => 960, 'h' => 480,
                    'environment' => VideotronContent::normalizeEnvironmentProps(['sensors' => ['temperature']])],
                ['z' => 2, 'type' => 'colorful', 'x' => 0, 'y' => 480, 'w' => 1920, 'h' => 200,
                    'colorful' => VideotronContent::normalizeColorfulProps(['segments' => [
                        ['text' => 'Selamat ', 'color' => '#ffffff'],
                        ['text' => "Datang\ndi Kota", 'color' => '#facc15', 'bold' => true],
                    ]])],
                ['z' => 3, 'type' => 'stream', 'x' => 0, 'y' => 0, 'w' => 10, 'h' => 10, 'stream' => ['url' => 'rtmp://x/live']],
                ['z' => 4, 'type' => 'webpage', 'x' => 0, 'y' => 0, 'w' => 10, 'h' => 10, 'webpage' => ['url' => 'https://a.id', 'refresh_minutes' => 0]],
            ],
        ], $skipped);

        [$env, $text] = $pages[0]['widgets'];

        $this->assertSame('RT_MEDIA', $env['type']);
        $this->assertTrue($env['customLabel']['temperature']['enable']);
        $this->assertFalse($env['customLabel']['airHumidity']['enable']);
        $this->assertSame(600_000, $env['refreshPeriod']);

        $this->assertSame('ARCH_TEXT', $text['type']);
        $this->assertSame(['Selamat ', 'Datang'], array_column($text['lines'][0]['textAttributes'], 'content'));
        $this->assertSame('#facc15', $text['lines'][0]['textAttributes'][1]['textColor']);
        $this->assertSame('di Kota', $text['lines'][1]['textAttributes'][0]['content']);

        $this->assertCount(2, $skipped);
        $this->assertStringContainsString('Streaming Media dilewati', $skipped[0]);
        $this->assertStringContainsString('Web Page dilewati', $skipped[1]);
    }

    public function test_rendered_image_is_stored_as_media(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $processor = VideoProcessor::factory()->create();

        $component = Livewire::test(ManageVideoProcessorContents::class, ['record' => $processor->getRouteKey()])
            ->set('renderedUpload', UploadedFile::fake()->image('tabel.png', 400, 200));

        $media = $component->instance()->storeRendered('Tabel jadwal');

        $this->assertSame('image', $media['type']);
        $this->assertSame('Tabel jadwal', MediaFile::find($media['id'])->name);
        $this->assertSame([400, 200], [MediaFile::find($media['id'])->width, MediaFile::find($media['id'])->height]);
    }

    public function test_rendered_upload_rejects_non_images(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $processor = VideoProcessor::factory()->create();

        $component = Livewire::test(ManageVideoProcessorContents::class, ['record' => $processor->getRouteKey()])
            ->set('renderedUpload', UploadedFile::fake()->createWithContent('palsu.png', 'bukan gambar'));

        $this->assertNull($component->instance()->storeRendered('x'));
        $this->assertSame(0, MediaFile::count());
    }

    public function test_media_library_all_returns_both_types(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $processor = VideoProcessor::factory()->create();
        $this->image('a.png');
        $this->video();

        $page = Livewire::test(ManageVideoProcessorContents::class, ['record' => $processor->getRouteKey()])->instance();

        $this->assertEqualsCanonicalizing(['image', 'video'], array_column($page->mediaLibrary('all'), 'type'));
    }

    // ---------- Cut-to-Display ----------

    public function test_cut_to_display_crops_source_to_widget_size(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $processor = VideoProcessor::factory()->create(['screen_width' => 1920, 'screen_height' => 960]);
        $wide = MediaFile::create(['path' => Storage::disk('local')->putFileAs('media', UploadedFile::fake()->image('panorama.png', 600, 100), 'panorama.png')]);

        $page = Livewire::test(ManageVideoProcessorContents::class, ['record' => $processor->getRouteKey()])->instance();
        $result = $page->renderCut($wide->id, ['sx' => 200, 'sy' => 0, 'sw' => 200, 'sh' => 100, 'fit' => 'stretch'], 400, 200);

        $cut = MediaFile::find($result['id']);
        $this->assertSame('image', $cut->type);
        $this->assertSame([400, 200], [$cut->width, $cut->height]);
        $this->assertNotSame($wide->id, $cut->id);
    }

    public function test_cut_to_display_rejects_video_source_and_sanitizes_props(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $processor = VideoProcessor::factory()->create();
        $video = $this->video();

        $page = Livewire::test(ManageVideoProcessorContents::class, ['record' => $processor->getRouteKey()])->instance();

        $this->assertNull($page->renderCut($video->id, ['sw' => 10, 'sh' => 10], 100, 100));

        $props = VideotronContent::normalizeCutProps(['source_id' => '-3', 'sx' => -50, 'sw' => '12.6', 'fit' => 'zoom', 'render_key' => 'x y']);
        $this->assertSame(['source_id' => null, 'sx' => 0, 'sy' => 0, 'sw' => 13, 'sh' => 0, 'fit' => 'stretch', 'render_key' => null], $props);
    }

    // ---------- Halaman editor ----------

    public function test_editor_page_renders(): void
    {
        $processor = VideoProcessor::factory()->create();

        $this->actingAs(User::factory()->admin()->create())
            ->get(VideoProcessorResource::getUrl('contents', ['record' => $processor]))
            ->assertOk()
            ->assertSee('Page List')
            ->assertSee('Salin ke videotron lain')
            ->assertSee('Kirim');
    }

    public function test_editor_saves_widgets_and_drops_wrong_media(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $processor = VideoProcessor::factory()->create(['screen_width' => 1000, 'screen_height' => 500]);
        $image = $this->image('a.png');
        $video = $this->video();
        $page = $processor->contents()->create(['type' => VideotronContent::TYPE_LAYOUT, 'widgets' => []]);

        Livewire::test(ManageVideoProcessorContents::class, ['record' => $processor->getRouteKey()])
            ->call('savePages', [[
                'id' => $page->id,
                'title' => 'Promo pagi',
                'repeat_count' => 3,
                'is_active' => true,
                'widgets' => [[
                    'id' => 'w1', 'type' => 'image', 'x' => 900, 'y' => 0, 'w' => 400, 'h' => 300, 'z' => 1,
                    'items' => [['media_file_id' => $image->id, 'duration' => 7], ['media_file_id' => $video->id], ['media_file_id' => 999]],
                ]],
            ]]);

        $page->refresh();
        $this->assertSame('Promo pagi', $page->title);
        $this->assertSame(3, $page->repeat_count);
        $this->assertSame([['media_file_id' => $image->id, 'duration' => 7]], $page->widgets[0]['items']);
        // Dijepit ke dalam layar 1000×500: lebar 400 → x maksimal 600.
        $this->assertSame([600, 0, 400, 300], [$page->widgets[0]['x'], $page->widgets[0]['y'], $page->widgets[0]['w'], $page->widgets[0]['h']]);
    }

    public function test_editor_cannot_touch_pages_of_another_videotron(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $mine = VideoProcessor::factory()->create();
        $other = VideoProcessor::factory()->create();
        $foreign = $other->contents()->create(['type' => VideotronContent::TYPE_LAYOUT, 'title' => 'Asli', 'widgets' => []]);

        Livewire::test(ManageVideoProcessorContents::class, ['record' => $mine->getRouteKey()])
            ->call('savePages', [['id' => $foreign->id, 'title' => 'Dibajak']]);

        $this->assertSame('Asli', $foreign->refresh()->title);
    }

    public function test_page_list_operations(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $processor = VideoProcessor::factory()->create();
        $first = $processor->contents()->create(['type' => VideotronContent::TYPE_LAYOUT, 'title' => 'Satu', 'widgets' => []]);

        $component = Livewire::test(ManageVideoProcessorContents::class, ['record' => $processor->getRouteKey()])
            ->call('createPage')
            ->call('duplicatePage', $first->id);

        $this->assertSame(['Satu', 'Satu (salinan)', null], $processor->contents()->pluck('title')->all());

        $last = $processor->contents()->get()->last();
        $component->call('movePage', $last->id, 'up');
        $this->assertSame(['Satu', null, 'Satu (salinan)'], $processor->contents()->pluck('title')->all());

        $component->callAction('deletePage', arguments: ['page' => $first->id]);
        $this->assertSame(2, $processor->contents()->count());
    }

    public function test_media_library_lists_only_requested_type(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $processor = VideoProcessor::factory()->create();
        $this->image('a.png');
        $this->video();

        $page = Livewire::test(ManageVideoProcessorContents::class, ['record' => $processor->getRouteKey()])->instance();

        $videos = $page->mediaLibrary('video');
        $this->assertCount(1, $videos);
        $this->assertSame('video', $videos[0]['type']);
        $this->assertSame([], $page->mediaLibrary('dokumen'));

        $state = $page->editorState();
        $this->assertSame(['w' => 1920, 'h' => 1080], $state['canvas']);
    }

    // ---------- Helper ----------

    private function image(string $name): MediaFile
    {
        return MediaFile::create(['path' => Storage::disk('local')->putFileAs('media', UploadedFile::fake()->image($name, 64, 32), uniqid().'-'.$name)]);
    }

    private function video(): MediaFile
    {
        $bytes = "\x00\x00\x00\x18ftypmp42\x00\x00\x00\x00mp42isom".str_repeat("\x00", 64);
        Storage::disk('local')->put($path = 'media/'.uniqid().'.mp4', $bytes);

        return MediaFile::create(['path' => $path]);
    }
}