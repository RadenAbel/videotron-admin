<?php

namespace App\Models;

use App\Support\Mp4Duration;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Number;
use Illuminate\Validation\ValidationException;

/**
 * File media (gambar / video) di media library.
 *
 * Metadata (tipe, MIME, ukuran, dimensi, checksum) dibaca dari file yang sudah
 * tersimpan di server, bukan dari data kiriman browser, supaya tidak bisa dipalsukan.
 */
class MediaFile extends Model
{
    use HasFactory;

    public const TYPE_IMAGE = 'image';

    public const TYPE_VIDEO = 'video';

    public const TYPE_LABELS = [
        self::TYPE_IMAGE => 'Gambar',
        self::TYPE_VIDEO => 'Video',
    ];

    protected $fillable = [
        'name',
        'path',
        'original_name',
    ];

    protected $attributes = [
        'name' => null,
        'disk' => null,
        'type' => null,
        'size' => 0,
        'width' => null,
        'height' => null,
        'checksum' => null,
        'md5' => null,
        'duration_ms' => null,
        'mime_type' => null,
        'original_name' => null,
    ];

    protected function casts(): array
    {
        return [
            'size' => 'integer',
            'width' => 'integer',
            'height' => 'integer',
            'duration_ms' => 'integer',
        ];
    }

    protected static function booted(): void
    {
        static::saving(function (self $media): void {
            $media->disk ??= (string) config('videotron.media.disk', 'local');

            if (blank($media->name)) {
                $media->name = mb_substr(pathinfo((string) ($media->original_name ?: $media->path), PATHINFO_FILENAME), 0, 150) ?: 'Media';
            }

            if ($media->isDirty('path')) {
                $media->readMetadataFromStorage();
            }

            if (! $media->exists && ($userId = Auth::id())) {
                $media->uploaded_by = $userId;
            }
        });

        // File lama dihapus saat diganti atau saat record dihapus.
        static::updated(function (self $media): void {
            $old = $media->getOriginal('path');

            if ($media->wasChanged('path') && filled($old)) {
                Storage::disk($media->disk)->delete($old);
            }
        });

        static::deleted(function (self $media): void {
            if (filled($media->path)) {
                Storage::disk($media->disk)->delete($media->path);
            }

            // Lepas media ini dari widget Page di editor program.
            VideotronContent::removeMediaFromWidgets($media->id);
        });
    }

    public function readMetadataFromStorage(): void
    {
        $storage = Storage::disk($this->disk);

        if (! $storage->exists($this->path)) {
            throw ValidationException::withMessages(['path' => 'File tidak ditemukan di penyimpanan.']);
        }

        $mime = (string) $storage->mimeType($this->path);

        if (! in_array($mime, config('videotron.media.accepted_types', []), true)) {
            $storage->delete($this->path);

            throw ValidationException::withMessages(['path' => "Tipe file {$mime} tidak diizinkan."]);
        }

        $this->mime_type = $mime;
        $this->type = str_starts_with($mime, 'image/') ? self::TYPE_IMAGE : self::TYPE_VIDEO;
        $this->size = (int) $storage->size($this->path);
        $this->width = null;
        $this->height = null;

        $absolute = $storage->path($this->path);

        if ($this->type === self::TYPE_IMAGE) {
            // Gambar wajib benar-benar bisa dibaca sebagai gambar (bukan file lain yang diberi ekstensi .png/.jpg).
            $info = is_file($absolute) ? @getimagesize($absolute) : false;

            if (! $info) {
                $storage->delete($this->path);

                throw ValidationException::withMessages(['path' => 'File bukan gambar yang valid.']);
            }

            [$this->width, $this->height] = [$info[0], $info[1]];
        }

        // Durasi video (MP4/MOV) dibaca dari header file; WebM dibiarkan kosong.
        $this->duration_ms = ($this->type === self::TYPE_VIDEO && is_file($absolute))
            ? Mp4Duration::milliseconds($absolute)
            : null;

        $this->checksum = is_file($absolute) ? hash_file('sha256', $absolute) : null;
        $this->md5 = is_file($absolute) ? md5_file($absolute) : null;
    }

    public function isImage(): bool
    {
        return $this->type === self::TYPE_IMAGE;
    }

    public function isVideo(): bool
    {
        return $this->type === self::TYPE_VIDEO;
    }

    public function humanSize(): string
    {
        return Number::fileSize($this->size, precision: 1);
    }

    public function humanDuration(): ?string
    {
        if (! $this->duration_ms) {
            return null;
        }

        $seconds = (int) round($this->duration_ms / 1000);

        return sprintf('%d:%02d', intdiv($seconds, 60), $seconds % 60);
    }

    public function dimensions(): ?string
    {
        return $this->width && $this->height ? "{$this->width} × {$this->height}" : null;
    }

    /**
     * URL sementara (bertanda tangan) untuk pratinjau / diambil controller.
     */
    public function temporaryUrl(int $minutes = 30): ?string
    {
        try {
            return Storage::disk($this->disk)->temporaryUrl($this->path, now()->addMinutes($minutes));
        } catch (\Throwable $e) {
            // Biasanya: disk "local" belum diberi 'serve' => true di config/filesystems.php.
            report($e);

            return null;
        }
    }

    /** URL pratinjau singkat untuk editor (link bertanda tangan, berlaku 2 jam). */
    public function previewUrl(): ?string
    {
        return $this->temporaryUrl(120);
    }

    public function fileExists(): bool
    {
        try {
            return filled($this->path) && Storage::disk($this->disk)->exists($this->path);
        } catch (\Throwable) {
            return false;
        }
    }

    /**
     * Isi checksum/MD5 untuk media lama yang diunggah sebelum kolom ini ada.
     * VNNOX mewajibkan MD5 agar player bisa memverifikasi file yang diunduh.
     */
    public function ensureChecksums(): void
    {
        if (filled($this->md5) && filled($this->checksum)) {
            return;
        }

        try {
            $absolute = Storage::disk($this->disk)->path($this->path);
        } catch (\Throwable) {
            return;
        }

        if (! is_file($absolute)) {
            return;
        }

        $this->forceFill([
            'checksum' => $this->checksum ?: hash_file('sha256', $absolute),
            'md5' => $this->md5 ?: md5_file($absolute),
        ])->saveQuietly();
    }

    public function contents(): HasMany
    {
        return $this->hasMany(VideotronContent::class);
    }

    public function uploader(): BelongsTo
    {
        return $this->belongsTo(User::class, 'uploaded_by');
    }
}