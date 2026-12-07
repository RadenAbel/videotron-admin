<?php

namespace Tests\Feature;

use App\Filament\Resources\VideoProcessors\Pages\CreateVideoProcessor;
use App\Filament\Resources\VideoProcessors\Pages\EditVideoProcessor;
use App\Filament\Resources\VideoProcessors\Pages\ListVideoProcessors;
use App\Filament\Resources\VideoProcessors\VideoProcessorResource;
use App\Models\User;
use App\Models\VideoProcessor;
use Filament\Facades\Filament;
use Illuminate\Database\Eloquent\MassAssignmentException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Tests\TestCase;

class VideoProcessorTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Filament::setCurrentPanel(Filament::getPanel('admin'));
    }

    // ---------- Akses & keamanan ----------

    public function test_guest_is_redirected_to_breeze_login(): void
    {
        $this->get('/admin')->assertRedirect(route('login'));
        $this->get(VideoProcessorResource::getUrl('index'))->assertRedirect(route('login'));
    }

    public function test_non_admin_user_cannot_access_panel(): void
    {
        $this->actingAs(User::factory()->create())
            ->get(VideoProcessorResource::getUrl('index'))
            ->assertForbidden();
    }

    public function test_inactive_admin_cannot_access_panel(): void
    {
        $this->actingAs(User::factory()->admin()->inactive()->create())
            ->get('/admin')
            ->assertForbidden();
    }

    public function test_inactive_admin_cannot_log_in(): void
    {
        $user = User::factory()->admin()->inactive()->create();

        $this->post('/login', ['email' => $user->email, 'password' => 'password']);

        $this->assertGuest();
    }

    public function test_public_registration_is_disabled(): void
    {
        $this->get('/register')->assertNotFound();
        $this->post('/register', [])->assertNotFound();
    }

    public function test_responses_include_security_headers(): void
    {
        $this->get('/login')
            ->assertHeader('X-Frame-Options', 'SAMEORIGIN')
            ->assertHeader('X-Content-Type-Options', 'nosniff');
    }

    public function test_admin_ip_allowlist_blocks_other_ips(): void
    {
        config(['videotron.admin_allowed_ips' => ['10.101.0.0/16']]);

        $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.5'])
            ->get('/login')
            ->assertForbidden();

        $this->withServerVariables(['REMOTE_ADDR' => '10.101.3.4'])
            ->get('/login')
            ->assertOk();
    }

    // ---------- CRUD ----------

    public function test_admin_can_view_list_page(): void
    {
        $processors = VideoProcessor::factory()->count(3)->create();

        $this->actingAs(User::factory()->admin()->create());

        Livewire::test(ListVideoProcessors::class)
            ->assertOk()
            ->assertCanSeeTableRecords($processors);
    }

    public function test_admin_can_add_video_processor_ip(): void
    {
        $admin = User::factory()->admin()->create();
        $this->actingAs($admin);

        Livewire::test(CreateVideoProcessor::class)
            ->fillForm([
                'name' => 'Videotron Simpang Lima',
                'ip_address' => '10.101.12.34',
                'port' => 5200,
                'brand' => 'novastar',
                'is_active' => true,
            ])
            ->call('create')
            ->assertHasNoFormErrors();

        $this->assertDatabaseHas('video_processors', [
            'name' => 'Videotron Simpang Lima',
            'ip_address' => '10.101.12.34',
            'ip_long' => ip2long('10.101.12.34'),
            'created_by' => $admin->id,
            'updated_by' => $admin->id,
        ]);
    }

    public function test_ip_outside_videotron_network_is_rejected(): void
    {
        $this->actingAs(User::factory()->admin()->create());

        Livewire::test(CreateVideoProcessor::class)
            ->fillForm(['name' => 'Salah jaringan', 'ip_address' => '192.168.1.10'])
            ->call('create')
            ->assertHasFormErrors(['ip_address']);

        $this->assertDatabaseCount('video_processors', 0);
    }

    public function test_duplicate_ip_is_rejected(): void
    {
        VideoProcessor::factory()->create(['ip_address' => '10.101.1.1']);
        $this->actingAs(User::factory()->admin()->create());

        Livewire::test(CreateVideoProcessor::class)
            ->fillForm(['name' => 'Duplikat', 'ip_address' => '10.101.1.1'])
            ->call('create')
            ->assertHasFormErrors(['ip_address' => 'unique']);
    }

    public function test_admin_can_edit_without_tripping_unique_rule_on_own_ip(): void
    {
        $processor = VideoProcessor::factory()->create(['ip_address' => '10.101.5.5']);
        $this->actingAs(User::factory()->admin()->create());

        Livewire::test(EditVideoProcessor::class, ['record' => $processor->getRouteKey()])
            ->fillForm(['name' => 'Nama baru', 'ip_address' => '10.101.5.5'])
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertSame('Nama baru', $processor->refresh()->name);
    }

    public function test_model_rejects_invalid_ip_even_outside_the_form(): void
    {
        $this->expectException(ValidationException::class);

        VideoProcessor::create(['name' => 'Bypass', 'ip_address' => '8.8.8.8']);
    }

    public function test_tracking_columns_cannot_be_mass_assigned(): void
    {
        // Di luar production, Model::shouldBeStrict() membuat percobaan ini gagal keras.
        $this->expectException(MassAssignmentException::class);

        new VideoProcessor(['name' => 'X', 'ip_address' => '10.101.9.9', 'created_by' => 999]);
    }
}