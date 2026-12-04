// ==========================================
// SERVICE WORKER (PWA + Firebase Cloud Messaging)
// ==========================================
// Satu service worker untuk dua tugas, karena satu scope hanya boleh punya satu:
//   1) PWA: menyimpan "app shell" (halaman, CSS, JS, ikon) dan menampilkan halaman
//      offline.html saat tidak ada koneksi.
//   2) Notifikasi push dari Firebase (pesan masuk saat tab ditutup / di latar belakang).
//
// Aturan penting: permintaan ke API (/backend/...) TIDAK PERNAH disimpan di cache
// karena berisi data pribadi dan harus selalu terbaru. Scope service worker ini
// hanya folder frontend/, dan semua yang di luar scope dibiarkan langsung ke jaringan.

const CACHE_VERSION = 'serene-v1';
const SCOPE_PATH = new URL('./', self.location).pathname; // mis. /chat-app/frontend/

// Dimuat saat instalasi agar halaman offline dan tampilannya selalu tersedia
const PRECACHE = [
    'offline.html',
    'css/style.css',
    'manifest.webmanifest',
    'icons/icon-192.png',
    'icons/icon-512.png'
];

self.addEventListener('install', (event) => {
    event.waitUntil(
        caches.open(CACHE_VERSION)
            .then((cache) => cache.addAll(PRECACHE))
            .then(() => self.skipWaiting())
    );
});

self.addEventListener('activate', (event) => {
    event.waitUntil(
        caches.keys()
            .then((keys) => Promise.all(
                keys.filter((key) => key !== CACHE_VERSION).map((key) => caches.delete(key))
            ))
            .then(() => self.clients.claim())
    );
});

// Strategi: jaringan dulu (agar pembaruan kode langsung terlihat), cache sebagai cadangan.
self.addEventListener('fetch', (event) => {
    const request = event.request;
    const url = new URL(request.url);

    // Hanya GET, satu origin, dan di dalam folder frontend/ (API & CDN tidak disentuh)
    if (request.method !== 'GET' ||
        url.origin !== self.location.origin ||
        !url.pathname.startsWith(SCOPE_PATH)) {
        return;
    }

    event.respondWith(
        fetch(request)
            .then((response) => {
                if (response.ok && response.type === 'basic') {
                    const copy = response.clone();
                    caches.open(CACHE_VERSION).then((cache) => cache.put(request, copy));
                }
                return response;
            })
            .catch(() =>
                caches.match(request).then((cached) => {
                    if (cached) {
                        return cached;
                    }
                    // Navigasi halaman tanpa cache -> halaman offline
                    if (request.mode === 'navigate') {
                        return caches.match('offline.html');
                    }
                    return Response.error();
                })
            )
    );
});


// ==========================================
// FIREBASE CLOUD MESSAGING (notifikasi di latar belakang)
// ==========================================
// Dibungkus try/catch: jika konfigurasi kosong atau CDN Google tidak terjangkau,
// fitur PWA di atas tetap berjalan.
try {
    importScripts('firebase-config.js');

    if (self.FIREBASE_CONFIG && self.FIREBASE_CONFIG.apiKey) {
        const base = `https://www.gstatic.com/firebasejs/${self.FIREBASE_SDK_VERSION}`;
        importScripts(`${base}/firebase-app-compat.js`, `${base}/firebase-messaging-compat.js`);

        firebase.initializeApp(self.FIREBASE_CONFIG);
        const messaging = firebase.messaging();

        // Pesan "data-only" dari backend: kita sendiri yang menampilkan notifikasinya.
        // (Jika tab sedang terbuka, halaman yang menangani lewat onMessage.)
        messaging.onBackgroundMessage((payload) => {
            const data = payload.data || {};

            return self.registration.showNotification(data.title || 'Serene Messaging', {
                body: data.body || '',
                icon: 'icons/icon-192.png',
                badge: 'icons/icon-192.png',
                tag: data.sender_id || 'serene-message', // pesan dari orang yang sama digabung
                renotify: true,
                data: { url: data.url || 'chat.html' }
            });
        });
    }
} catch (error) {
    console.warn('Firebase Messaging tidak aktif di service worker:', error);
}

// Mengetuk notifikasi: fokuskan tab yang sudah ada, atau buka aplikasi
self.addEventListener('notificationclick', (event) => {
    event.notification.close();

    const target = new URL(
        (event.notification.data && event.notification.data.url) || 'chat.html',
        self.registration.scope
    ).href;

    event.waitUntil(
        self.clients.matchAll({ type: 'window', includeUncontrolled: true }).then((windows) => {
            for (const client of windows) {
                if (client.url.startsWith(self.registration.scope) && 'focus' in client) {
                    return client.focus();
                }
            }
            return self.clients.openWindow(target);
        })
    );
});
