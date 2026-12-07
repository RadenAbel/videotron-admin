<?php

namespace Tests\Feature;

use App\Jobs\PublishVideotronContent;
use App\Models\MediaFile;
use App\Models\VideoProcessor;
use App\Models\VideotronContent;
use App\Services\Publishing\PublishResult;
use App\Services\Connectivity\ConnectivityChecker;
use App\Services\Vnnox\VnnoxClient;
use App\Services\Vnnox\VnnoxPlayerImporter;
use Illuminate\Validation\ValidationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class VnnoxTest extends TestCase
{
    use RefreshDatabase;

    private const BASE = 'https://open-test.vnnox.com';

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('local');
        Storage::disk('local')->buildTemporaryUrlsUsing(fn (string $path): string => 'https://files.test/'.$path);

        config([
            'videotron.media.disk' => 'local',
            'videotron.vnnox.base_url' => self::BASE,
            'videotron.vnnox.app_key' => 'test-key',
            'videotron.vnnox.app_secret' => 'test-secret',
        ]);
    }

    public function test_checksum_is_sha256_of_secret_nonce_and_time(): void
    {
        $headers = app(VnnoxClient::class)->authHeaders('abc12345', 1700000000);

        $this->assertSame('test-key', $headers['AppKey']);
        $this->assertSame('1700000000', $headers['CurTime']);
        $this->assertSame(hash('sha256', 'test-secret'.'abc12345'.'1700000000'), $headers['CheckSum']);
    }

    public function test_player_list_is_paginated_and_normalised(): void
    {
        Http::fake([
            self::BASE.'/v2/player/list?start=0*' => Http::response([
                'total' => 101,
                'rows' => array_map(fn (int $i) => ['playerId' => "p{$i}", 'name' => "Player {$i}", 'onlineStatus' => 1], range(1, 100)),
            ]),
            self::BASE.'/v2/player/list?start=100*' => Http::response([
                'total' => 101,
                'rows' => [['playerId' => 'p101', 'name' => 'Simpang Lima', 'sn' => 'SN-9', 'ip' => '10.101.1.5', 'onlineStatus' => 0]],
            ]),
        ]);

        $players = app(VnnoxClient::class)->players(fresh: true);

        $this->assertCount(101, $players);
        $this->assertSame(['playerId' => 'p101', 'name' => 'Simpang Lima', 'sn' => 'SN-9', 'ip' => '10.101.1.5', 'online' => false, 'lastOnlineTime' => null], $players[100]);
        Http::assertSent(fn (Request $request): bool => $request->hasHeader('CheckSum') && $request->hasHeader('AppKey', 'test-key'));
    }

    public function test_playlist_is_published_as_full_screen_pages(): void
    {
        Http::fake([self::BASE.'/v2/player/program/normal' => Http::response(['success' => ['player-1'], 'fail' => []])]);

        $processor = VideoProcessor::factory()->create(['brand' => 'novastar', 'vnnox_player_id' => 'player-1']);
        $image = MediaFile::create(['path' => Storage::disk('local')->putFileAs('media', UploadedFile::fake()->image('promo.png', 64, 32), 'promo.png')]);

        $processor->contents()->create(['type' => VideotronContent::TYPE_MEDIA, 'media_file_id' => $image->id, 'duration_seconds' => 8]);
        $processor->contents()->create(['type' => VideotronContent::TYPE_STREAM, 'stream_url' => 'https://e.com/live.m3u8', 'title' => 'Siaran']);

        PublishVideotronContent::dispatchSync($processor);

        $processor->refresh();
        $this->assertSame(PublishResult::SUCCESS, $processor->publish_status);
        $this->assertStringContainsString('Siaran', (string) $processor->publish_error); // stream dicatat dilewati

        Http::assertSent(function (Request $request) use ($image): bool {
            $widget = $request['pages'][0]['widgets'][0] ?? [];

            return $request->url() === self::BASE.'/v2/player/program/normal'
                && $request['playerIds'] === ['player-1']
                && count($request['pages']) === 1
                && $widget['type'] === 'PICTURE'
                && $widget['duration'] === 8000
                && $widget['md5'] === $image->md5
                && $widget['url'] === 'https://files.test/'.$image->path
                && $widget['size'] === $image->size
                && $widget['layout'] === ['x' => '0%', 'y' => '0%', 'width' => '100%', 'height' => '100%'];
        });
    }

    public function test_unlinked_videotron_is_not_sent(): void
    {
        Http::fake();

        $processor = VideoProcessor::factory()->create(['brand' => 'novastar']);
        $processor->contents()->create(['type' => VideotronContent::TYPE_STREAM, 'stream_url' => 'https://e.com/live.m3u8']);

        PublishVideotronContent::dispatchSync($processor);

        $this->assertSame(PublishResult::UNSUPPORTED, $processor->refresh()->publish_status);
        Http::assertNothingSent();
    }

    public function test_api_error_is_recorded_as_failed(): void
    {
        Http::fake([self::BASE.'/*' => Http::response(['message' => 'invalid sign'], 401)]);

        $processor = VideoProcessor::factory()->create(['brand' => 'novastar', 'vnnox_player_id' => 'player-1']);
        $image = MediaFile::create(['path' => Storage::disk('local')->putFileAs('media', UploadedFile::fake()->image('a.png', 10, 10), 'a.png')]);
        $processor->contents()->create(['type' => VideotronContent::TYPE_MEDIA, 'media_file_id' => $image->id]);

        PublishVideotronContent::dispatchSync($processor);

        $processor->refresh();
        $this->assertSame(PublishResult::FAILED, $processor->publish_status);
        $this->assertStringContainsString('invalid sign', (string) $processor->publish_error);
    }

    // ---------- Videotron tanpa IP & impor dari VNNOX ----------

    private function fakePlayers(array $rows): void
    {
        Http::fake([self::BASE.'/v2/player/list*' => Http::response(['total' => count($rows), 'rows' => $rows])]);
    }

    public function test_videotron_needs_ip_or_vnnox_player(): void
    {
        $this->expectException(ValidationException::class);

        VideoProcessor::create(['name' => 'Tanpa IP', 'brand' => 'novastar']);
    }

    public function test_videotron_linked_to_vnnox_may_have_no_ip(): void
    {
        $processor = VideoProcessor::create(['name' => 'Via VNNOX', 'brand' => 'novastar', 'vnnox_player_id' => 'p-1']);

        $this->assertNull($processor->ip_address);
        $this->assertNull($processor->ip_long);
        $this->assertSame('Status online VNNOX', $processor->checkMethodLabel());
    }

    public function test_import_creates_videotrons_and_only_keeps_ips_in_network(): void
    {
        VideoProcessor::factory()->create(['vnnox_player_id' => 'sudah-ada', 'ip_address' => '10.101.9.9']);

        $this->fakePlayers([
            ['playerId' => 'a', 'name' => 'Simpang Lima', 'sn' => 'SN-A', 'ip' => '10.101.2.3', 'onlineStatus' => 1],
            ['playerId' => 'b', 'name' => 'Alun-alun', 'sn' => 'SN-B', 'ip' => '36.90.1.2', 'onlineStatus' => 1],
            ['playerId' => 'c', 'name' => 'Duplikat IP', 'ip' => '10.101.9.9', 'onlineStatus' => 0],
            ['playerId' => 'sudah-ada', 'name' => 'Lama', 'onlineStatus' => 1],
        ]);

        $importer = app(VnnoxPlayerImporter::class);

        $this->assertSame(['a', 'b', 'c'], array_column($importer->unlinkedPlayers(), 'playerId'));

        $result = $importer->import(['a', 'b', 'c', 'sudah-ada']);

        $this->assertCount(3, $result['created']);
        $this->assertSame(['sudah-ada'], $result['skipped']);

        $this->assertDatabaseHas('video_processors', ['vnnox_player_id' => 'a', 'ip_address' => '10.101.2.3', 'brand' => 'novastar', 'name' => 'Simpang Lima']);
        $this->assertDatabaseHas('video_processors', ['vnnox_player_id' => 'b', 'ip_address' => null]); // IP publik tidak dipakai
        $this->assertDatabaseHas('video_processors', ['vnnox_player_id' => 'c', 'ip_address' => null]); // IP sudah dipakai
    }

    public function test_connectivity_uses_vnnox_status_when_ip_is_empty(): void
    {
        $this->fakePlayers([
            ['playerId' => 'on', 'name' => 'A', 'onlineStatus' => 1],
            ['playerId' => 'off', 'name' => 'B', 'onlineStatus' => 0],
        ]);

        $checker = app(ConnectivityChecker::class);

        $online = $checker->check(VideoProcessor::create(['name' => 'A', 'vnnox_player_id' => 'on']));
        $offline = $checker->check(VideoProcessor::create(['name' => 'B', 'vnnox_player_id' => 'off']));
        $missing = $checker->check(VideoProcessor::create(['name' => 'C', 'vnnox_player_id' => 'hilang']));

        $this->assertTrue($online->online);
        $this->assertSame('vnnox', $online->method);
        $this->assertFalse($offline->online);
        $this->assertFalse($missing->online);
    }
}