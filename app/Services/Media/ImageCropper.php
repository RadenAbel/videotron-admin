<?php

namespace App\Services\Media;

use App\Models\MediaFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Cut-to-Display: potong bagian gambar sumber dan sesuaikan ke ukuran area di layar.
 * Dikerjakan di server (PHP GD) dari file asli, lalu disimpan sebagai media baru.
 */
class ImageCropper
{
    /** Batas piksel gambar sumber agar memori server aman (~ 12.000 × 12.000). */
    public const MAX_SOURCE_PIXELS = 150_000_000;

    public static function available(): bool
    {
        return function_exists('imagecreatefromstring') && function_exists('imagecopyresampled');
    }

    /**
     * @param  array{sx: int, sy: int, sw: int, sh: int, fit: string}  $cut
     */
    public function cut(MediaFile $source, array $cut, int $outW, int $outH, ?string $name = null): MediaFile
    {
        if (! static::available()) {
            throw new RuntimeException('Ekstensi PHP GD belum aktif. Aktifkan "extension=gd" di php.ini lalu restart server.');
        }

        if (! $source->isImage() || ! $source->width || ! $source->height) {
            throw new RuntimeException('Sumber Cut-to-Display harus berupa gambar.');
        }

        if ($source->width * $source->height > self::MAX_SOURCE_PIXELS) {
            throw new RuntimeException('Gambar sumber terlalu besar untuk dipotong di server.');
        }

        $outW = max(16, min(8192, $outW));
        $outH = max(16, min(8192, $outH));

        // Jepit area potong ke dalam gambar sumber.
        $sx = min(max(0, (int) $cut['sx']), $source->width - 1);
        $sy = min(max(0, (int) $cut['sy']), $source->height - 1);
        $sw = max(1, min((int) ($cut['sw'] ?: $source->width), $source->width - $sx));
        $sh = max(1, min((int) ($cut['sh'] ?: $source->height), $source->height - $sy));

        $binary = Storage::disk($source->disk)->get($source->path);
        $src = $binary !== null ? @imagecreatefromstring($binary) : false;

        if (! $src) {
            throw new RuntimeException('Gambar sumber tidak bisa dibaca.');
        }

        $dst = imagecreatetruecolor($outW, $outH);
        imagefill($dst, 0, 0, imagecolorallocate($dst, 0, 0, 0));

        [$dx, $dy, $dw, $dh] = [0, 0, $outW, $outH];

        if (($cut['fit'] ?? 'stretch') === 'contain') {
            $scale = min($outW / $sw, $outH / $sh);
            $dw = max(1, (int) round($sw * $scale));
            $dh = max(1, (int) round($sh * $scale));
            $dx = (int) floor(($outW - $dw) / 2);
            $dy = (int) floor(($outH - $dh) / 2);
        }

        imagecopyresampled($dst, $src, $dx, $dy, $sx, $sy, $dw, $dh, $sw, $sh);

        ob_start();
        imagejpeg($dst, null, 92);
        $jpeg = (string) ob_get_clean();
        imagedestroy($src);
        imagedestroy($dst);

        $disk = (string) config('videotron.media.disk');
        $path = trim((string) config('videotron.media.directory'), '/').'/'.Str::uuid().'.jpg';
        Storage::disk($disk)->put($path, $jpeg, ['visibility' => 'private']);

        return MediaFile::create([
            'path' => $path,
            'name' => mb_substr($name ?: 'Potongan '.$source->name, 0, 150),
            'original_name' => 'cut-'.$source->id.'.jpg',
        ]);
    }
}