<?php

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * Memastikan sebuah nilai adalah IPv4 yang valid DAN berada di jaringan videotron
 * (default 10.101.0.0/16 alias 10.101.*.*, bisa diubah lewat VIDEOTRON_NETWORK).
 *
 * Validasi sengaja ketat:
 *  - format dotted-decimal murni, tanpa spasi, tanpa leading zero (010.101.1.1 ditolak,
 *    karena beberapa library jaringan membacanya sebagai oktal)
 *  - alamat network & broadcast (10.101.0.0 dan 10.101.255.255) ditolak
 */
final class VideotronIp implements ValidationRule
{
    private const OCTET = '(?:25[0-5]|2[0-4][0-9]|1[0-9]{2}|[1-9]?[0-9])';

    public function __construct(private readonly ?string $network = null)
    {
    }

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        $error = self::check($value, $this->network ?? (string) config('videotron.allowed_network'));

        if ($error !== null) {
            $fail($error);
        }
    }

    /**
     * Mengembalikan pesan error, atau null jika valid. Dibuat static & murni
     * supaya mudah diuji tanpa mem-boot Laravel.
     */
    public static function check(mixed $value, string $cidr): ?string
    {
        $octet = self::OCTET;

        if (! is_string($value) || ! preg_match("/^{$octet}\\.{$octet}\\.{$octet}\\.{$octet}$/D", $value)) {
            return 'Format alamat IP tidak valid. Gunakan format IPv4, contoh: 10.101.1.20.';
        }

        [$networkIp, $bits] = array_pad(explode('/', $cidr, 2), 2, '32');
        $network = ip2long($networkIp);
        $bits = filter_var($bits, FILTER_VALIDATE_INT, ['options' => ['min_range' => 0, 'max_range' => 32]]);

        if ($network === false || $bits === false) {
            return 'Konfigurasi jaringan videotron (VIDEOTRON_NETWORK) tidak valid.';
        }

        $mask = $bits === 0 ? 0 : ((0xFFFFFFFF << (32 - $bits)) & 0xFFFFFFFF);
        $network &= $mask;
        $broadcast = $network | (~$mask & 0xFFFFFFFF);
        $ip = ip2long($value);

        if (($ip & $mask) !== $network) {
            return "Alamat IP harus berada di jaringan videotron {$cidr}.";
        }

        if ($bits <= 30 && ($ip === $network || $ip === $broadcast)) {
            return 'Alamat network dan broadcast tidak boleh dipakai sebagai IP video processor.';
        }

        return null;
    }
}