/*
 * Service worker Videotron Admin.
 *
 * Sengaja TIDAK menyimpan halaman/data admin ke cache: semua permintaan
 * langsung ke server, sehingga data selalu terbaru dan halaman yang butuh
 * login tidak tertinggal di perangkat. Yang di-cache hanya halaman offline.
 */
const CACHE = 'videotron-admin-v1';
const OFFLINE_URL = '/offline.html';

self.addEventListener('install', (event) => {
    event.waitUntil(
        caches.open(CACHE).then((cache) => cache.add(new Request(OFFLINE_URL, { cache: 'reload' }))),
    );
    self.skipWaiting();
});

self.addEventListener('activate', (event) => {
    event.waitUntil(
        caches.keys()
            .then((keys) => Promise.all(keys.filter((key) => key !== CACHE).map((key) => caches.delete(key))))
            .then(() => self.clients.claim()),
    );
});

self.addEventListener('fetch', (event) => {
    const request = event.request;

    // Hanya navigasi halaman (GET) yang ditangani: tampilkan halaman offline jika jaringan putus.
    if (request.method !== 'GET' || request.mode !== 'navigate') {
        return;
    }

    event.respondWith(
        fetch(request).catch(() => caches.match(OFFLINE_URL)),
    );
});