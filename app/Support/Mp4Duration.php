<?php

namespace App\Support;

/**
 * Membaca durasi video MP4 / MOV (format ISO BMFF) langsung dari header file,
 * tanpa butuh ffmpeg/ffprobe. Cukup membaca box "moov" > "mvhd".
 *
 * Mengembalikan durasi dalam milidetik, atau null jika tidak bisa dibaca
 * (mis. file rusak, WebM, atau format lain).
 */
final class Mp4Duration
{
    public static function milliseconds(string $path): ?int
    {
        // Cek dulu agar fopen tidak memicu warning untuk file yang tidak ada / tidak bisa dibaca.
        if (! is_file($path) || ! is_readable($path)) {
            return null;
        }

        $fp = fopen($path, 'rb');

        if ($fp === false) {
            return null;
        }

        try {
            $fileSize = filesize($path) ?: 0;
            $moov = self::findBox($fp, 0, $fileSize, 'moov');

            if ($moov === null) {
                return null;
            }

            $mvhd = self::findBox($fp, $moov['data'], $moov['end'], 'mvhd');

            return $mvhd === null ? null : self::readMvhd($fp, $mvhd['data']);
        } finally {
            fclose($fp);
        }
    }

    /**
     * Cari box dengan tipe tertentu di antara offset [$start, $end).
     *
     * @param  resource  $fp
     * @return array{data: int, end: int}|null  data = awal isi box, end = akhir box
     */
    private static function findBox($fp, int $start, int $end, string $type): ?array
    {
        $offset = $start;
        $guard = 0;

        while ($offset + 8 <= $end && $guard++ < 10_000) {
            fseek($fp, $offset);
            $header = fread($fp, 8);

            if ($header === false || strlen($header) < 8) {
                return null;
            }

            $size = unpack('N', substr($header, 0, 4))[1];
            $boxType = substr($header, 4, 4);
            $headerSize = 8;

            if ($size === 1) {
                // ukuran 64-bit
                $large = fread($fp, 8);

                if ($large === false || strlen($large) < 8) {
                    return null;
                }

                $size = unpack('J', $large)[1];
                $headerSize = 16;
            } elseif ($size === 0) {
                // box berlanjut sampai akhir file / induk
                $size = $end - $offset;
            }

            if ($size < $headerSize) {
                return null; // file rusak
            }

            if ($boxType === $type) {
                return ['data' => $offset + $headerSize, 'end' => min($offset + $size, $end)];
            }

            $offset += $size;
        }

        return null;
    }

    /** @param resource $fp */
    private static function readMvhd($fp, int $offset): ?int
    {
        fseek($fp, $offset);
        $versionAndFlags = fread($fp, 4);

        if ($versionAndFlags === false || strlen($versionAndFlags) < 4) {
            return null;
        }

        $version = ord($versionAndFlags[0]);

        if ($version === 1) {
            $data = fread($fp, 28); // creation(8) modification(8) timescale(4) duration(8)

            if ($data === false || strlen($data) < 28) {
                return null;
            }

            $timescale = unpack('N', substr($data, 16, 4))[1];
            $duration = unpack('J', substr($data, 20, 8))[1];
        } else {
            $data = fread($fp, 16); // creation(4) modification(4) timescale(4) duration(4)

            if ($data === false || strlen($data) < 16) {
                return null;
            }

            $timescale = unpack('N', substr($data, 8, 4))[1];
            $duration = unpack('N', substr($data, 12, 4))[1];
        }

        if ($timescale <= 0 || $duration <= 0) {
            return null;
        }

        return (int) round($duration * 1000 / $timescale);
    }
}