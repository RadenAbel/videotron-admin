<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\MassPrunable;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Satu catatan pengiriman konten ke satu videotron.
 * Dibuat & diisi oleh job PublishVideotronContent (tidak bisa diubah dari panel).
 */
class PublishLog extends Model
{
    use MassPrunable;

    public const TRIGGER_LABELS = [
        'manual' => 'Manual',
        'bulk' => 'Kirim massal',
        'copy' => 'Salin program',
        'auto' => 'Otomatis (jadwal)',
    ];

    public const STATUS_LABELS = [
        'running' => 'Sedang dikirim',
        'success' => 'Berhasil',
        'failed' => 'Gagal',
        'unsupported' => 'Belum didukung',
    ];

    public const STATUS_COLORS = [
        'running' => 'warning',
        'success' => 'success',
        'failed' => 'danger',
        'unsupported' => 'gray',
    ];

    protected $guarded = ['id'];

    protected $attributes = [
        'user_id' => null,
        'message' => null,
        'page_count' => 0,
        'pages' => null,
        'started_at' => null,
        'finished_at' => null,
    ];

    protected function casts(): array
    {
        return [
            'pages' => 'array',
            'page_count' => 'integer',
            'started_at' => 'datetime',
            'finished_at' => 'datetime',
        ];
    }

    /** Catatan lebih tua dari batas simpan dihapus otomatis (php artisan model:prune). */
    public function prunable(): Builder
    {
        return static::query()->where('created_at', '<', now()->subDays(max(1, (int) config('videotron.publishing.log_days', 90))));
    }

    public function durationSeconds(): ?int
    {
        return $this->started_at && $this->finished_at ? (int) $this->started_at->diffInSeconds($this->finished_at) : null;
    }

    public function videoProcessor(): BelongsTo
    {
        return $this->belongsTo(VideoProcessor::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}