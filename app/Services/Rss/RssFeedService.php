<?php

namespace App\Services\Rss;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use SimpleXMLElement;
use Throwable;

/**
 * Membaca feed RSS 2.0 / Atom dan mengambil judul-judul terbarunya.
 *
 * Karena URL diisi pengguna dan diambil oleh server, ada pengaman SSRF:
 *  - hanya http/https, port standar,
 *  - host harus ter-resolve ke IP publik (IP privat/internal/loopback ditolak),
 *  - redirect tidak diikuti, ada batas waktu & batas ukuran.
 */
class RssFeedService
{
    /** Pengganti resolver DNS (untuk pengujian). fn (string $host): list<string> */
    public static ?\Closure $resolveUsing = null;
    /**
     * @return array{ok: bool, title?: ?string, items?: list<array{title: string, date: ?string}>, message?: string}
     */
    public function fetch(string $url, int $limit = 10): array
    {
        $problem = static::urlProblem($url);

        if ($problem !== null) {
            return ['ok' => false, 'message' => $problem];
        }

        $cacheKey = 'rss:feed:'.sha1($url);
        $body = Cache::get($cacheKey);

        if (! is_string($body)) {
            $body = $this->download($url);

            if (is_array($body)) {
                return $body; // pesan error
            }

            Cache::put($cacheKey, $body, now()->addMinutes(max(1, (int) config('videotron.rss.cache_minutes', 15))));
        }

        $feed = static::parse($body, $limit);

        return $feed ?? ['ok' => false, 'message' => 'Isi alamat tersebut bukan feed RSS/Atom yang valid.'];
    }

    /** @return string|array{ok: false, message: string} */
    private function download(string $url): string|array
    {
        // Cek ulang IP tepat sebelum mengunduh (mengurangi celah DNS rebinding).
        if (($problem = static::hostProblem((string) parse_url($url, PHP_URL_HOST))) !== null) {
            return ['ok' => false, 'message' => $problem];
        }

        try {
            $response = Http::timeout((int) config('videotron.rss.timeout', 8))
                ->withOptions(['allow_redirects' => false])
                ->withHeaders(['Accept' => 'application/rss+xml, application/atom+xml, application/xml;q=0.9, text/xml;q=0.8'])
                ->get($url);
        } catch (Throwable $e) {
            Log::warning('Gagal mengambil feed RSS.', ['url' => $url, 'error' => $e->getMessage()]);

            return ['ok' => false, 'message' => 'Feed tidak bisa diakses (waktu habis atau alamat tidak ditemukan).'];
        }

        if ($response->redirect()) {
            return ['ok' => false, 'message' => 'Alamat feed mengalihkan ke alamat lain. Pakai alamat feed akhirnya secara langsung.'];
        }

        if (! $response->successful()) {
            return ['ok' => false, 'message' => "Feed menolak permintaan (HTTP {$response->status()})."];
        }

        $body = $response->body();

        if (strlen($body) > (int) config('videotron.rss.max_bytes', 2 * 1024 * 1024)) {
            return ['ok' => false, 'message' => 'Ukuran feed terlalu besar.'];
        }

        return $body;
    }

    /** Alasan URL ditolak, atau null jika boleh. */
    public static function urlProblem(string $url): ?string
    {
        $parts = parse_url(trim($url));

        if (! is_array($parts) || ! in_array(strtolower($parts['scheme'] ?? ''), ['http', 'https'], true) || blank($parts['host'] ?? null)) {
            return 'Alamat feed harus diawali http:// atau https://.';
        }

        if (isset($parts['user']) || isset($parts['pass'])) {
            return 'Alamat feed tidak boleh berisi username/password.';
        }

        if (isset($parts['port']) && ! in_array((int) $parts['port'], [80, 443], true)) {
            return 'Alamat feed hanya boleh memakai port standar (80/443).';
        }

        return static::hostProblem($parts['host']);
    }

    private static function hostProblem(string $host): ?string
    {
        $host = trim($host, '[]');

        if ($host === '' || strtolower($host) === 'localhost') {
            return 'Alamat feed tidak boleh mengarah ke server internal.';
        }

        $ips = filter_var($host, FILTER_VALIDATE_IP)
            ? [$host]
            : (static::$resolveUsing ? (static::$resolveUsing)($host) : (gethostbynamel($host) ?: []));

        if ($ips === []) {
            return 'Nama domain feed tidak ditemukan.';
        }

        foreach ($ips as $ip) {
            if (! filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)) {
                return 'Alamat feed tidak boleh mengarah ke jaringan internal/privat.';
            }
        }

        return null;
    }

    /**
     * @return array{ok: true, title: ?string, items: list<array{title: string, date: ?string}>}|null
     */
    public static function parse(string $xml, int $limit = 10): ?array
    {
        if (trim($xml) === '' || stripos($xml, '<!ENTITY') !== false) {
            return null; // tolak DTD entity (mencegah XXE / billion laughs)
        }

        $previous = libxml_use_internal_errors(true);

        try {
            $doc = simplexml_load_string($xml, SimpleXMLElement::class, LIBXML_NONET | LIBXML_NOCDATA);
        } catch (Throwable) {
            $doc = false;
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($previous);
        }

        if (! $doc instanceof SimpleXMLElement) {
            return null;
        }

        $limit = max(1, min(30, $limit));
        $items = [];
        $title = null;

        if (isset($doc->channel)) { // RSS 2.0
            $title = static::clean((string) $doc->channel->title);
            foreach ($doc->channel->item as $item) {
                $items[] = ['title' => static::clean((string) $item->title), 'date' => static::date((string) $item->pubDate)];
            }
        } elseif (isset($doc->item)) { // RSS 1.0 (RDF)
            $title = static::clean((string) ($doc->channel->title ?? ''));
            foreach ($doc->item as $item) {
                $items[] = ['title' => static::clean((string) $item->title), 'date' => null];
            }
        } elseif (isset($doc->entry)) { // Atom
            $title = static::clean((string) $doc->title);
            foreach ($doc->entry as $entry) {
                $items[] = ['title' => static::clean((string) $entry->title), 'date' => static::date((string) ($entry->updated ?: $entry->published))];
            }
        } else {
            return null;
        }

        $items = array_values(array_filter($items, fn (array $i): bool => $i['title'] !== ''));

        return ['ok' => true, 'title' => $title ?: null, 'items' => array_slice($items, 0, $limit)];
    }

    private static function clean(string $text): string
    {
        $text = html_entity_decode(strip_tags($text), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $text = preg_replace('/\s+/u', ' ', $text) ?? '';

        return mb_substr(trim($text), 0, 300);
    }

    private static function date(string $value): ?string
    {
        if (trim($value) === '') {
            return null;
        }

        try {
            return (new \DateTimeImmutable($value))->format(DATE_ATOM);
        } catch (Throwable) {
            return null;
        }
    }
}