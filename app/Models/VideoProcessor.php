<?php

namespace App\Models;

use App\Rules\VideotronIp;
use App\Services\Connectivity\ConnectivityResult;
use App\Services\Publishing\PublishResult;
use Database\Factories\VideoProcessorFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Validator;

class VideoProcessor extends Model
{
    /** @use HasFactory<VideoProcessorFactory> */
    use HasFactory;

    /**
     * Kolom yang boleh diisi massal. ip_long, created_by, updated_by
     * sengaja TIDAK ada di sini; nilainya diisi otomatis oleh model.
     */
    protected $fillable = [
        'name',
        'location',
        'bmkg_adm4',
        'vnnox_player_id',
        'vnnox_player_name',
        'ip_address',
        'port',
        'screen_width',
        'screen_height',
        'brand',
        'notes',
        'is_active',
    ];

    protected $attributes = [
        'is_active' => true,
        'is_online' => null,
        'latency_ms' => null,
        'last_check_error' => null,
        'last_checked_at' => null,
        'last_seen_at' => null,
        'bmkg_adm4' => null,
        'vnnox_player_id' => null,
        'vnnox_player_name' => null,
        'publish_status' => null,
        'published_at' => null,
        'publish_error' => null,
        'published_signature' => null,
        'screen_width' => null,
        'screen_height' => null,
    ];

    public const PUBLISH_STATUS_LABELS = [
        'queued' => 'Dalam antrean',
        'success' => 'Terkirim',
        'failed' => 'Gagal',
        'unsupported' => 'Belum didukung',
    ];

    /** Format kode wilayah adm4 BMKG, mis. 31.71.03.1001 */
    public const ADM4_PATTERN = '/^\d{2}\.\d{2}\.\d{2}\.\d{4}$/';

    public const CONNECTIVITY_LABELS = [
        'online' => 'Online',
        'offline' => 'Offline',
        'unknown' => 'Belum dicek',
    ];

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
            'port' => 'integer',
            'screen_width' => 'integer',
            'screen_height' => 'integer',
            'ip_long' => 'integer',
            'is_online' => 'boolean',
            'latency_ms' => 'integer',
            'last_checked_at' => 'datetime',
            'last_seen_at' => 'datetime',
            'published_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::saving(function (self $processor): void {
            $ip = trim((string) $processor->ip_address);
            $processor->ip_address = $ip !== '' ? $ip : null;

            // Defense in depth: validasi tetap jalan walau data masuk
            // dari luar form Filament (seeder, tinker, impor VNNOX, API kelak).
            // IP boleh kosong hanya jika videotron terhubung ke player VNNOX.
            Validator::make(
                ['ip_address' => $processor->ip_address, 'vnnox_player_id' => $processor->vnnox_player_id],
                ['ip_address' => ['required_without:vnnox_player_id', 'nullable', new VideotronIp()]],
                ['ip_address.required_without' => 'Isi alamat IP atau hubungkan videotron ke player VNNOX.'],
            )->validate();

            $processor->ip_long = $processor->ip_address !== null ? ip2long($processor->ip_address) : null;

            if ($userId = Auth::id()) {
                if (! $processor->exists) {
                    $processor->created_by = $userId;
                }

                $processor->updated_by = $userId;
            }
        });
    }

    public static function brandOptions(): array
    {
        return config('videotron.brands', []);
    }

    /** Lebar kanvas/layar dalam piksel (default dari config bila belum diisi). */
    public function canvasWidth(): int
    {
        return $this->screen_width ?: (int) config('videotron.default_screen.width', 1920);
    }

    public function canvasHeight(): int
    {
        return $this->screen_height ?: (int) config('videotron.default_screen.height', 1080);
    }

    public function brandLabel(): ?string
    {
        return $this->brand ? (static::brandOptions()[$this->brand] ?? $this->brand) : null;
    }

    /**
     * Simpan hasil cek koneksi. saveQuietly(): tidak memicu event saving,
     * jadi tidak mengubah updated_by dan tidak dianggap "edit data".
     */
    public function recordConnectivity(ConnectivityResult $result): void
    {
        $this->forceFill([
            'is_online' => $result->online,
            'latency_ms' => $result->latencyMs,
            'last_check_error' => $result->error ? mb_substr($result->error, 0, 255) : null,
            'last_checked_at' => now(),
            'last_seen_at' => $result->online ? now() : $this->last_seen_at,
        ])->saveQuietly();
    }

    public function markPublishQueued(): void
    {
        $this->forceFill(['publish_status' => 'queued', 'publish_error' => null])->saveQuietly();
    }

    public function recordPublish(PublishResult $result, ?string $signature = null): void
    {
        $this->forceFill([
            'published_signature' => $result->successful() ? $signature : $this->published_signature,
            'publish_status' => $result->status,
            'publish_error' => filled($result->message) ? mb_substr((string) $result->message, 0, 255) : null,
            'published_at' => $result->successful() ? now() : $this->published_at,
        ])->saveQuietly();
    }

    /** @return 'online'|'offline'|'unknown' */
    public function connectivityStatus(): string
    {
        return match ($this->is_online) {
            true => 'online',
            false => 'offline',
            default => 'unknown',
        };
    }

    public function connectivitySummary(): ?string
    {
        if (! $this->last_checked_at) {
            return null;
        }

        $ago = 'dicek '.$this->last_checked_at->diffForHumans();

        return $this->is_online && $this->latency_ms !== null
            ? "{$this->latency_ms} ms · {$ago}"
            : $ago;
    }

    public function checkMethodLabel(): string
    {
        return match (true) {
            blank($this->ip_address) => 'Status online VNNOX',
            (bool) $this->port => "Port TCP {$this->port}",
            default => 'Ping (ICMP)',
        };
    }

    public static function connectivityColor(string $status): string
    {
        return match ($status) {
            'online' => 'success',
            'offline' => 'danger',
            default => 'gray',
        };
    }

    public function contents(): HasMany
    {
        return $this->hasMany(VideotronContent::class)->orderBy('sort_order');
    }

    public static function publishStatusColor(?string $status): string
    {
        return match ($status) {
            'success' => 'success',
            'failed' => 'danger',
            'queued' => 'warning',
            default => 'gray',
        };
    }

    public function publishLogs(): HasMany
    {
        return $this->hasMany(PublishLog::class)->latest();
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function updater(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by');
    }
}