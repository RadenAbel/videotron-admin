<?php

namespace App\Services\Connectivity;

use App\Models\VideoProcessor;
use App\Rules\VideotronIp;
use App\Services\Vnnox\VnnoxClient;
use Illuminate\Support\Facades\Process;
use Throwable;

/**
 * Mengecek apakah video processor bisa dihubungi dari server aplikasi.
 *
 *  - Port diisi   -> koneksi TCP ke port tsb (layanan benar-benar bisa diakses)
 *  - Port kosong  -> ping ICMP (perangkat menyala & terjangkau jaringan)
 *
 * Keamanan:
 *  - IP divalidasi ulang ke jaringan videotron sebelum dicek, sehingga fitur ini
 *    tidak bisa dipakai untuk "menembak" alamat di luar 10.101.0.0/16.
 *  - Ping dijalankan sebagai array argumen (tanpa shell) -> kebal command injection.
 */
class ConnectivityChecker
{
    public function check(VideoProcessor $processor): ConnectivityResult
    {
        $ip = (string) $processor->ip_address;

        // Videotron tanpa IP (dikelola lewat VNNOX): pakai status online dari VNNOX.
        if ($ip === '') {
            return filled($processor->vnnox_player_id)
                ? $this->vnnox((string) $processor->vnnox_player_id)
                : ConnectivityResult::offline('Belum ada alamat IP maupun player VNNOX.', 'none');
        }

        if (VideotronIp::check($ip, (string) config('videotron.allowed_network')) !== null) {
            return ConnectivityResult::offline('IP berada di luar jaringan videotron, pengecekan dibatalkan.', 'none');
        }

        return $processor->port
            ? $this->tcp($ip, (int) $processor->port)
            : $this->ping($ip);
    }

    public function tcp(string $ip, int $port): ConnectivityResult
    {
        $timeout = $this->timeout();
        $errno = 0;
        $errstr = '';

        $start = hrtime(true);
        $socket = @stream_socket_client("tcp://{$ip}:{$port}", $errno, $errstr, $timeout);
        $elapsed = $this->elapsedMs($start);

        if ($socket === false) {
            $reason = trim($errstr) !== '' ? ': '.trim($errstr) : '';

            return ConnectivityResult::offline("Port {$port} tidak dapat dihubungi{$reason}", 'tcp');
        }

        fclose($socket);

        return ConnectivityResult::online($elapsed, 'tcp');
    }

    public function ping(string $ip): ConnectivityResult
    {
        $seconds = max(1, (int) ceil($this->timeout()));

        $command = PHP_OS_FAMILY === 'Windows'
            ? ['ping', '-n', '1', '-w', (string) ($seconds * 1000), $ip]
            : ['ping', '-c', '1', '-W', (string) $seconds, $ip];

        $start = hrtime(true);

        try {
            $result = Process::timeout($seconds + 3)->run($command);
        } catch (Throwable $e) {
            return ConnectivityResult::offline('Perintah ping tidak dapat dijalankan: '.$e->getMessage(), 'ping');
        }

        $elapsed = $this->elapsedMs($start);
        $output = $result->output();

        // Windows bisa exit code 0 walau isinya "Destination host unreachable"
        // (balasan dari gateway), jadi wajib ada "TTL=" dari perangkat tujuan.
        if (! $result->successful() || stripos($output, 'ttl=') === false) {
            return ConnectivityResult::offline('Tidak ada balasan ping dari perangkat.', 'ping');
        }

        // Ambil waktu dari output: "time=3ms", "time<1ms", "time=0.512 ms", "waktu=1ms"
        if (preg_match('/(?:time|waktu)\s*[=<]\s*([\d.,]+)\s*ms/i', $output, $m)) {
            $elapsed = (int) max(1, round((float) str_replace(',', '.', $m[1])));
        }

        return ConnectivityResult::online($elapsed, 'ping');
    }

    public function vnnox(string $playerId): ConnectivityResult
    {
        $start = hrtime(true);

        try {
            $players = app(VnnoxClient::class)->players();
        } catch (Throwable $e) {
            return ConnectivityResult::offline('Status VNNOX tidak bisa diambil: '.$e->getMessage(), 'vnnox');
        }

        foreach ($players as $player) {
            if ($player['playerId'] === $playerId) {
                return $player['online']
                    ? ConnectivityResult::online($this->elapsedMs($start), 'vnnox')
                    : ConnectivityResult::offline('Player tercatat offline di VNNOX.', 'vnnox');
            }
        }

        return ConnectivityResult::offline('Player tidak ditemukan di akun VNNOX.', 'vnnox');
    }

    private function timeout(): float
    {
        return max(0.5, (float) config('videotron.connectivity.timeout', 2));
    }

    private function elapsedMs(int|float $start): int
    {
        return (int) round((hrtime(true) - $start) / 1_000_000);
    }
}