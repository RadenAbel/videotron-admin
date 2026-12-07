<?php

namespace Tests\Feature;

use App\Filament\Resources\PublishLogs\PublishLogResource;
use App\Filament\Resources\Users\Pages\CreateUser;
use App\Filament\Resources\Users\Pages\EditUser;
use App\Filament\Resources\Users\UserResource;
use App\Filament\Resources\VideoProcessors\Pages\ManageVideoProcessorContents;
use App\Filament\Resources\VideoProcessors\VideoProcessorResource;
use App\Jobs\PublishVideotronContent;
use App\Models\PublishLog;
use App\Models\User;
use App\Models\VideoProcessor;
use App\Models\VideotronContent;
use App\Services\Publishing\ContentPublisher;
use App\Services\Publishing\PlaylistManifest;
use App\Services\Publishing\PublishResult;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Livewire\Livewire;
use Tests\TestCase;

class RolesAndPublishingTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Filament::setCurrentPanel(Filament::getPanel('admin'));
    }

    // ---------- Peran pengguna ----------

    public function test_viewer_can_look_but_not_change(): void
    {
        $processor = VideoProcessor::factory()->create();
        $this->actingAs(User::factory()->viewer()->create());

        $this->get(VideoProcessorResource::getUrl('index'))->assertOk();
        $this->get(VideoProcessorResource::getUrl('view', ['record' => $processor]))->assertOk();
        $this->get(PublishLogResource::getUrl('index'))->assertOk();

        $this->get(VideoProcessorResource::getUrl('create'))->assertForbidden();
        $this->get(VideoProcessorResource::getUrl('edit', ['record' => $processor]))->assertForbidden();
        $this->get(VideoProcessorResource::getUrl('contents', ['record' => $processor]))->assertForbidden();
        $this->get(UserResource::getUrl('index'))->assertForbidden();
    }

    public function test_operator_manages_content_but_not_videotrons_or_users(): void
    {
        $processor = VideoProcessor::factory()->create();
        $operator = User::factory()->operator()->create();
        $this->actingAs($operator);

        $this->get(VideoProcessorResource::getUrl('contents', ['record' => $processor]))->assertOk();
        $this->assertTrue($operator->can('publish', $processor));

        $this->get(VideoProcessorResource::getUrl('create'))->assertForbidden();
        $this->get(VideoProcessorResource::getUrl('edit', ['record' => $processor]))->assertForbidden();
        $this->get(UserResource::getUrl('index'))->assertForbidden();
    }

    public function test_user_without_role_cannot_enter_panel(): void
    {
        $this->actingAs(User::factory()->create())->get('/admin')->assertForbidden();
    }

    public function test_admin_creates_user_with_role(): void
    {
        $this->actingAs(User::factory()->admin()->create());

        Livewire::test(CreateUser::class)
            ->fillForm([
                'name' => 'Operator Satu',
                'email' => 'operator@contoh.id',
                'password' => 'Rahasia#2026kuat',
                'password_confirmation' => 'Rahasia#2026kuat',
                'role' => 'operator',
                'is_active' => true,
            ])
            ->call('create')
            ->assertHasNoFormErrors();

        $user = User::where('email', 'operator@contoh.id')->firstOrFail();
        $this->assertSame('operator', $user->role);
        $this->assertFalse($user->is_admin);
        $this->assertTrue($user->canManageContent());
    }

    public function test_admin_cannot_demote_or_deactivate_self(): void
    {
        $admin = User::factory()->admin()->create();
        $this->actingAs($admin);

        Livewire::test(EditUser::class, ['record' => $admin->getRouteKey()])
            ->fillForm(['role' => 'viewer'])
            ->call('save')
            ->assertHasFormErrors(['role']);

        Livewire::test(EditUser::class, ['record' => $admin->getRouteKey()])
            ->fillForm(['is_active' => false])
            ->call('save')
            ->assertHasFormErrors(['is_active']);

        $this->assertSame('admin', $admin->refresh()->role);
        $this->assertTrue($admin->is_active);
    }

    public function test_role_cannot_be_mass_assigned(): void
    {
        $user = User::factory()->create();

        // Di luar produksi Laravel menolak keras (exception); di produksi kolom diabaikan.
        try {
            $user->update(['role' => 'admin', 'is_admin' => true]);
        } catch (\Illuminate\Database\Eloquent\MassAssignmentException) {
            // diharapkan
        }

        $this->assertNull($user->refresh()->role);
        $this->assertFalse($user->is_admin);
        $this->assertFalse($user->isActiveAdmin());
    }

    // ---------- Riwayat pengiriman ----------

    public function test_publish_is_logged_with_user_and_pages(): void
    {
        $user = User::factory()->operator()->create();
        $processor = $this->processorWithDriver(PublishResult::success('OK'));
        $processor->contents()->create(['type' => VideotronContent::TYPE_LAYOUT, 'title' => 'Info', 'duration_seconds' => 12, 'widgets' => [
            ['type' => 'text', 'text' => ['content' => 'Halo']],
        ]]);

        PublishVideotronContent::dispatchSync($processor, 'manual', $user->id);

        $log = PublishLog::sole();
        $this->assertSame('success', $log->status);
        $this->assertSame('manual', $log->trigger);
        $this->assertSame($user->id, $log->user_id);
        $this->assertSame(1, $log->page_count);
        $this->assertSame('Info', $log->pages[0]['title']);
        $this->assertSame(['Teks'], $log->pages[0]['widgets']);
        $this->assertNotNull($log->finished_at);
    }

    public function test_failed_publish_is_logged(): void
    {
        $processor = $this->processorWithDriver(PublishResult::success());

        PublishVideotronContent::dispatchSync($processor, 'auto');

        $log = PublishLog::sole();
        $this->assertSame('failed', $log->status);
        $this->assertSame('auto', $log->trigger);
        $this->assertNull($log->user_id);
        $this->assertStringContainsString('Tidak ada konten', $log->message);
    }

    public function test_old_logs_are_pruned(): void
    {
        config(['videotron.publishing.log_days' => 30]);
        $processor = VideoProcessor::factory()->create();
        $old = PublishLog::create(['video_processor_id' => $processor->id, 'trigger' => 'manual', 'status' => 'success']);
        $old->forceFill(['created_at' => now()->subDays(31)])->save();
        PublishLog::create(['video_processor_id' => $processor->id, 'trigger' => 'manual', 'status' => 'success']);

        $this->artisan('model:prune', ['--model' => [PublishLog::class]])->assertSuccessful();

        $this->assertSame(1, PublishLog::count());
    }

    // ---------- Kirim ke banyak videotron ----------

    public function test_program_is_copied_and_scaled_to_other_videotrons(): void
    {
        $from = VideoProcessor::factory()->create(['screen_width' => 1920, 'screen_height' => 1080]);
        $to = VideoProcessor::factory()->create(['screen_width' => 960, 'screen_height' => 540]);
        $to->contents()->create(['type' => VideotronContent::TYPE_LAYOUT, 'title' => 'Lama', 'widgets' => []]);

        $from->contents()->create([
            'type' => VideotronContent::TYPE_LAYOUT,
            'title' => 'Promo',
            'valid_until' => '2026-12-31',
            'schedules' => [['start' => '08:00', 'end' => '17:00', 'days' => [1, 2, 3, 4, 5]]],
            'widgets' => [['id' => 'w1', 'type' => 'text', 'x' => 100, 'y' => 200, 'w' => 800, 'h' => 100, 'text' => ['content' => 'Halo', 'font_size' => 60]]],
        ]);

        $this->assertSame(1, VideotronContent::copyProgram($from, $to, true));

        $copy = $to->contents()->sole();
        $widget = $copy->widgets[0];
        $this->assertSame('Promo', $copy->title);
        $this->assertSame('2026-12-31', $copy->valid_until->toDateString());
        $this->assertSame(['Sen–Jum · 08:00–17:00'], $copy->scheduleLines());
        $this->assertSame([50, 100, 400, 50], [$widget['x'], $widget['y'], $widget['w'], $widget['h']]);
        $this->assertSame(30, $widget['text']['font_size']);
        $this->assertNotSame('w1', $widget['id']);
        $this->assertSame(1, $from->contents()->count()); // sumber tidak berubah
    }

    public function test_copy_action_copies_and_queues_publish(): void
    {
        Queue::fake();
        $operator = User::factory()->operator()->create();
        $this->actingAs($operator);

        $from = VideoProcessor::factory()->create();
        $from->contents()->create(['type' => VideotronContent::TYPE_LAYOUT, 'title' => 'Promo', 'widgets' => []]);
        [$a, $b] = VideoProcessor::factory()->count(2)->create();

        Livewire::test(ManageVideoProcessorContents::class, ['record' => $from->getRouteKey()])
            ->callAction('copyProgram', data: ['targets' => [$a->id, $b->id], 'mode' => 'append', 'send_now' => true]);

        $this->assertSame(['Promo'], $a->contents()->pluck('title')->all());
        $this->assertSame(['Promo'], $b->contents()->pluck('title')->all());
        Queue::assertPushed(PublishVideotronContent::class, 2);
        Queue::assertPushed(PublishVideotronContent::class, fn ($job) => $job->trigger === 'copy' && $job->userId === $operator->id);
    }

    private function processorWithDriver(PublishResult $result): VideoProcessor
    {
        $driver = new class($result) implements ContentPublisher
        {
            public function __construct(private PublishResult $result)
            {
            }

            public function publish(VideoProcessor $processor, PlaylistManifest $manifest): PublishResult
            {
                return $this->result;
            }
        };

        $this->app->instance($driver::class, $driver);
        config(['videotron.publishing.drivers' => ['novastar' => $driver::class]]);

        return VideoProcessor::factory()->create(['brand' => 'novastar']);
    }
}