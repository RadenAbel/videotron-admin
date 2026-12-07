<?php

return [

    /*
    | Jaringan tempat video processor videotron berada (format CIDR).
    | 10.101.0.0/16 = semua alamat 10.101.*.*
    */
    'allowed_network' => env('VIDEOTRON_NETWORK', '10.101.0.0/16'),

    /*
    | Daftar IP / CIDR yang boleh membuka web admin, dipisah koma.
    | Contoh: ADMIN_ALLOWED_IPS="10.101.0.0/16,192.168.10.5"
    | Kosongkan untuk mengizinkan semua IP (tetap wajib login).
    | Jika aplikasi berada di belakang reverse proxy / load balancer,
    | atur juga TrustProxies agar IP klien terbaca dengan benar.
    */
    'admin_allowed_ips' => array_values(array_filter(array_map(
        'trim',
        explode(',', (string) env('ADMIN_ALLOWED_IPS', ''))
    ))),

    /*
    | Pengecekan koneksi video processor.
    | timeout: batas waktu (detik) per pengecekan ping / koneksi TCP.
    */
    'connectivity' => [
        'timeout' => (float) env('VIDEOTRON_CHECK_TIMEOUT', 2),
    ],

    /*
    | Zona waktu untuk jadwal & masa berlaku konten (jam di lokasi videotron).
    */
    'timezone' => env('VIDEOTRON_TIMEZONE', 'Asia/Jakarta'),

    /*
    | Resolusi layar default untuk kanvas editor bila belum diisi per videotron.
    */
    'default_screen' => [
        'width' => (int) env('VIDEOTRON_SCREEN_WIDTH', 1920),
        'height' => (int) env('VIDEOTRON_SCREEN_HEIGHT', 1080),
    ],

    /*
    | Media library (gambar & video untuk videotron).
    | max_size_kb: batas ukuran per file. Pastikan upload_max_filesize dan
    | post_max_size di php.ini minimal sebesar ini.
    */
    'media' => [
        'disk' => env('VIDEOTRON_MEDIA_DISK', 'local'),
        'directory' => 'media',
        'max_size_kb' => (int) env('VIDEOTRON_MEDIA_MAX_KB', 512000), // 500 MB
        'accepted_types' => [
            'image/jpeg',
            'image/png',
            'image/webp',
            'image/gif',
            'video/mp4',
            'video/webm',
            'video/quicktime',
        ],
        'default_image_duration' => 10, // detik
    ],

    /*
    | Cuaca BMKG: https://api.bmkg.go.id/publik/prakiraan-cuaca?adm4={kode}
    | Wajib mencantumkan BMKG sebagai sumber data.
    */
    'bmkg' => [
        'endpoint' => env('BMKG_ENDPOINT', 'https://api.bmkg.go.id/publik/prakiraan-cuaca'),
        'cache_minutes' => (int) env('BMKG_CACHE_MINUTES', 30),
        'timeout' => (int) env('BMKG_TIMEOUT', 8),
    ],

    /*
    | Widget RSS: feed dibaca oleh server, judulnya dikirim sebagai teks berjalan.
    */
    'rss' => [
        'cache_minutes' => (int) env('RSS_CACHE_MINUTES', 15),
        'timeout' => (int) env('RSS_TIMEOUT', 8),
        'max_bytes' => (int) env('RSS_MAX_BYTES', 2 * 1024 * 1024),
    ],

    /*
    | Pengiriman konten langsung ke controller videotron.
    | Driver per merek (key = key di 'brands'). Merek tanpa driver memakai
    | UnsupportedPublisher yang memberi pesan jelas, bukan gagal diam-diam.
    */
    'publishing' => [
        'drivers' => [
            'novastar' => \App\Services\Publishing\Drivers\VnnoxPublisher::class,
        ],

        // Kirim ulang otomatis bila susunan konten yang sedang tayang berubah karena jadwal.
        // Lama penyimpanan riwayat pengiriman (hari); dibersihkan oleh model:prune.
        'log_days' => (int) env('VIDEOTRON_PUBLISH_LOG_DAYS', 90),
        'auto_sync' => (bool) env('VIDEOTRON_AUTO_SYNC', true),

        // Berapa lama URL media (bertanda tangan) berlaku untuk diunduh player.
        'media_url_ttl_minutes' => (int) env('VIDEOTRON_MEDIA_URL_TTL', 10080), // 7 hari
    ],

    /*
    | NovaCloud / VNNOX Open API (NovaStar).
    | base_url: domain region akun Anda (terlihat setelah login ke NovaCloud
    | Open Platform), mis. https://open-us.vnnox.com
    */
    'vnnox' => [
        'base_url' => env('VNNOX_BASE_URL'),
        'app_key' => env('VNNOX_APP_KEY'),
        'app_secret' => env('VNNOX_APP_SECRET'),
        'timeout' => (int) env('VNNOX_TIMEOUT', 30),
    ],

    /*
    | Merek video processor yang umum dipakai. Tambahkan sesuai kebutuhan.
    */
    'brands' => [
        'novastar' => 'NovaStar',
        'colorlight' => 'Colorlight',
        'linsn' => 'Linsn',
        'huidu' => 'Huidu',
        'kystar' => 'Kystar',
        'lainnya' => 'Lainnya',
    ],

];