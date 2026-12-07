<?php

namespace Tests\Feature;

use App\Jobs\CheckVideoProcessorConnectivity;
use App\Models\VideoProcessor;
use App\Services\Connectivity\ConnectivityChecker;
use App\Services\Connectivity\ConnectivityResult;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Process;
use Mockery\MockInterface;
use Tests\TestCase;

class ConnectivityTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config(['videotron.connectivity.timeout' => 1]);
    }

    // ---------- TCP ----------

    public function test_tcp_check_is_online_when_port_is_open(): void
    {
        $server = stream_socket_server('tcp://127.0.0.1:0');
        $port = (int) substr(strrchr(stream_socket_get_name($server, false), ':'), 1);

        $result = app(ConnectivityChecker::class)->tcp('127.0.0.1', $port);

        fclose($server);

        $this->assertTrue($result->online);
        $this->assertSame('tcp', $result->method);
    }

    public function test_tcp_check_is_offline_when_port_is_closed(): void
    {
        $server = stream_socket_server('tcp://127.0.0.1:0');
        $port = (int) substr(strrchr(stream_socket_get_name($server, false), ':'), 1);
        fclose($server);

        $result = app(ConnectivityChecker::class)->tcp('127.0.0.1', $port);

        $this->assertFalse($result->online);
        $this->assertNotNull($result->error);
    }

    // ---------- Ping ----------

    public function test_ping_reply_is_online_with_latency(): void
    {
        Process::fake(['*' => Process::result(output: 'Reply from 10.101.1.1: bytes=32 time=7ms TTL=64')]);

        $result = app(ConnectivityChecker::class)->ping('10.101.1.1');

        $this->assertTrue($result->online);
        $this->assertSame(7, $result->latencyMs);
    }

    public function test_linux_ping_output_is_parsed(): void
    {
        Process::fake(['*' => Process::result(output: '64 bytes from 10.101.1.1: icmp_seq=1 ttl=64 time=2.4 ms')]);

        $result = app(ConnectivityChecker::class)->ping('10.101.1.1');

        $this->assertTrue($result->online);
        $this->assertSame(2, $result->latencyMs);
    }

    public function test_windows_unreachable_with_exit_code_zero_is_offline(): void
    {
        Process::fake(['*' => Process::result(output: 'Reply from 10.101.0.1: Destination host unreachable.', exitCode: 0)]);

        $this->assertFalse(app(ConnectivityChecker::class)->ping('10.101.1.1')->online);
    }

    public function test_failed_ping_is_offline(): void
    {
        Process::fake(['*' => Process::result(output: 'Request timed out.', exitCode: 1)]);

        $this->assertFalse(app(ConnectivityChecker::class)->ping('10.101.1.1')->online);
    }

    public function test_ping_is_used_when_port_is_empty(): void
    {
        Process::fake(['*' => Process::result(output: 'time=1ms TTL=64')]);
        $processor = VideoProcessor::factory()->create(['ip_address' => '10.101.4.4', 'port' => null]);

        $result = app(ConnectivityChecker::class)->check($processor);

        $this->assertSame('ping', $result->method);
        Process::assertRan(fn ($process) => in_array('10.101.4.4', (array) $process->command, true));
    }

    public function test_ip_outside_network_is_never_probed(): void
    {
        Process::fake();
        $processor = (new VideoProcessor)->forceFill(['name' => 'X', 'ip_address' => '8.8.8.8', 'port' => null]);

        $result = app(ConnectivityChecker::class)->check($processor);

        $this->assertFalse($result->online);
        Process::assertNothingRan();
    }

    // ---------- Penyimpanan hasil ----------

    public function test_result_is_recorded_without_touching_updated_by(): void
    {
        $processor = VideoProcessor::factory()->create();

        $processor->recordConnectivity(ConnectivityResult::online(12, 'tcp'));

        $processor->refresh();
        $this->assertTrue($processor->is_online);
        $this->assertSame(12, $processor->latency_ms);
        $this->assertNotNull($processor->last_seen_at);
        $this->assertNull($processor->updated_by);
    }

    public function test_going_offline_keeps_last_seen_at(): void
    {
        $processor = VideoProcessor::factory()->create();
        $processor->recordConnectivity(ConnectivityResult::online(5, 'ping'));
        $lastSeen = $processor->refresh()->last_seen_at;

        $this->travel(10)->minutes();
        $processor->recordConnectivity(ConnectivityResult::offline('Tidak ada balasan', 'ping'));

        $processor->refresh();
        $this->assertFalse($processor->is_online);
        $this->assertSame('Tidak ada balasan', $processor->last_check_error);
        $this->assertTrue($lastSeen->equalTo($processor->last_seen_at));
    }

    // ---------- Job & command ----------

    public function test_job_checks_and_records_status(): void
    {
        $processor = VideoProcessor::factory()->create();
        $this->mockChecker(ConnectivityResult::online(9, 'tcp'));

        CheckVideoProcessorConnectivity::dispatchSync($processor);

        $this->assertTrue($processor->refresh()->is_online);
    }

    public function test_command_checks_only_active_processors(): void
    {
        $active = VideoProcessor::factory()->create();
        $inactive = VideoProcessor::factory()->inactive()->create();
        $this->mockChecker(ConnectivityResult::offline('Port tertutup', 'tcp'));

        $this->artisan('videotron:check-status')->assertSuccessful();

        $this->assertFalse($active->refresh()->is_online);
        $this->assertNull($inactive->refresh()->is_online);
    }

    private function mockChecker(ConnectivityResult $result): void
    {
        $this->mock(ConnectivityChecker::class, function (MockInterface $mock) use ($result): void {
            $mock->shouldReceive('check')->andReturn($result);
        });
    }
}