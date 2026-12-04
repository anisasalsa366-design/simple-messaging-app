// ==========================================
// NOTIFIKASI PUSH (Firebase Cloud Messaging)
// ==========================================
// Alur: izin notifikasi -> Firebase JS SDK -> token perangkat -> disimpan ke backend
// (POST /api/notifications/token). Saat ada pesan masuk dan tab tidak sedang dilihat,
// backend mengirim lewat FCM dan service worker (sw.js) menampilkan notifikasinya.
//
// Fitur ini nonaktif otomatis (tombol bel disembunyikan) jika firebase-config.js belum
// diisi atau browser tidak mendukung. Bergantung pada apiRequest() dari app.js.

(function () {
    const PUSH_FLAG = 'sereneNotifications'; // '1' = pengguna mengaktifkan di browser ini
    const TOKEN_KEY = 'sereneFcmToken';

    const config = globalThis.FIREBASE_CONFIG || {};
    const vapidKey = globalThis.FIREBASE_VAPID_KEY || '';

    const supported =
        'Notification' in window &&
        'serviceWorker' in navigator &&
        'PushManager' in window;

    const configured = Boolean(config.apiKey && config.projectId && config.messagingSenderId && config.appId && vapidKey);

    let messaging = null;

    function store(key, value) {
        try {
            if (value === null) {
                localStorage.removeItem(key);
            } else {
                localStorage.setItem(key, value);
            }
        } catch (error) { /* penyimpanan diblokir: abaikan */ }
    }

    function read(key) {
        try { return localStorage.getItem(key); } catch (error) { return null; }
    }

    function loadScript(src) {
        return new Promise(function (resolve, reject) {
            const script = document.createElement('script');
            script.src = src;
            script.onload = resolve;
            script.onerror = function () { reject(new Error('Gagal memuat ' + src)); };
            document.head.appendChild(script);
        });
    }

    // Memuat Firebase JS SDK (library resmi Google/Firebase) hanya saat dibutuhkan
    async function getMessaging() {
        if (messaging) {
            return messaging;
        }

        if (!globalThis.firebase || !firebase.messaging) {
            const base = `https://www.gstatic.com/firebasejs/${globalThis.FIREBASE_SDK_VERSION}`;
            await loadScript(`${base}/firebase-app-compat.js`);
            await loadScript(`${base}/firebase-messaging-compat.js`);
        }

        if (!firebase.apps.length) {
            firebase.initializeApp(config);
        }

        messaging = firebase.messaging();

        // Pesan yang tiba saat halaman terbuka. Firebase mengirimnya ke sini selama jendela
        // browser masih "terlihat", termasuk saat pengguna sedang di aplikasi lain.
        // Karena itu yang diperiksa adalah FOKUS: hanya jika pengguna benar-benar sedang
        // memakai halaman ini, polling cukup menampilkan pesannya; selain itu tampilkan
        // notifikasi sistem.
        messaging.onMessage(async function (payload) {
            if (document.visibilityState === 'visible' && document.hasFocus()) {
                return;
            }

            const data = payload.data || {};

            try {
                const registration = await navigator.serviceWorker.ready;

                await registration.showNotification(data.title || 'Serene Messaging', {
                    body: data.body || '',
                    icon: 'icons/icon-192.png',
                    tag: data.sender_id || 'serene-message',
                    data: { url: data.url || 'chat.html' }
                });
            } catch (error) {
                // Izin dicabut di pengaturan browser: abaikan, pesan tetap muncul lewat polling
                console.warn('Notifikasi tidak dapat ditampilkan:', error);
            }
        });

        return messaging;
    }

    // Mengambil token perangkat dan menyimpannya ke backend
    async function registerToken() {
        const fcm = await getMessaging();
        const registration = await navigator.serviceWorker.ready;

        const token = await fcm.getToken({
            vapidKey: vapidKey,
            serviceWorkerRegistration: registration
        });

        if (!token) {
            throw new Error('Token notifikasi tidak tersedia.');
        }

        const { ok, result } = await apiRequest('/notifications/token', 'POST', { token: token });

        if (!ok) {
            throw new Error(result.message || 'Gagal menyimpan token notifikasi.');
        }

        store(TOKEN_KEY, token);
        return token;
    }

    // Menghapus token perangkat ini dari backend (dipakai saat logout / mematikan notifikasi)
    async function unregisterToken(alsoRevoke) {
        const token = read(TOKEN_KEY);

        if (!token) {
            return;
        }

        try {
            await apiRequest('/notifications/token', 'DELETE', { token: token });

            if (alsoRevoke && messaging) {
                await messaging.deleteToken();
            }
        } catch (error) {
            console.warn('Gagal menghapus token notifikasi:', error);
        }

        store(TOKEN_KEY, null);
    }

    function render(button) {
        const permission = Notification.permission;
        const enabled = permission === 'granted' && read(PUSH_FLAG) === '1';

        button.textContent = enabled ? '\u{1F514}' : '\u{1F515}';
        button.classList.toggle('active', enabled);

        if (permission === 'denied') {
            button.title = 'Notifications are blocked in your browser settings';
        } else {
            button.title = enabled ? 'Notifications on (click to turn off)' : 'Turn on notifications';
        }
    }

    async function enable(button) {
        const permission = await Notification.requestPermission();

        if (permission !== 'granted') {
            alert('Notification permission was not granted. You can allow it in your browser site settings.');
            render(button);
            return;
        }

        await registerToken();
        store(PUSH_FLAG, '1');
        render(button);
    }

    async function disable(button) {
        await unregisterToken(true);
        store(PUSH_FLAG, null);
        render(button);
    }

    // Simulasi pesan masuk: backend mengirim notifikasi contoh ke semua perangkat akun ini
    async function sendTest() {
        const { ok, result } = await apiRequest('/notifications/test', 'POST');

        if (!ok) {
            throw new Error(result.message || 'Failed to send test notification.');
        }
    }

    // API yang dipakai app.js
    globalThis.serenePush = {
        // Menghubungkan tombol bel (aktif/nonaktif) dan tombol uji. Tombol tetap
        // tersembunyi jika Firebase belum dikonfigurasi atau browser tidak mendukung.
        bindButtons: function (button, testButton) {
            if (!button || !supported || !configured) {
                return;
            }

            button.hidden = false;
            render(button);

            button.addEventListener('click', async function () {
                button.disabled = true;

                try {
                    if (Notification.permission === 'granted' && read(PUSH_FLAG) === '1') {
                        await disable(button);
                    } else {
                        await enable(button);
                    }
                } catch (error) {
                    console.error('Notification error:', error);
                    alert(error.message || 'Failed to change notification settings.');
                    render(button);
                } finally {
                    button.disabled = false;
                }
            });

            if (testButton) {
                testButton.hidden = false;

                testButton.addEventListener('click', async function () {
                    testButton.disabled = true;

                    try {
                        if (Notification.permission !== 'granted' || read(PUSH_FLAG) !== '1') {
                            alert('Turn on notifications first (bell icon).');
                            return;
                        }

                        await sendTest();
                    } catch (error) {
                        console.error('Test notification error:', error);
                        alert(error.message);
                    } finally {
                        testButton.disabled = false;
                    }
                });
            }

            // Sudah pernah diaktifkan: perbarui token diam-diam (token bisa berganti, dan
            // akun yang login sekarang harus terdaftar sebagai pemilik perangkat ini).
            if (Notification.permission === 'granted' && read(PUSH_FLAG) === '1') {
                registerToken().catch(function (error) {
                    console.warn('Pembaruan token notifikasi gagal:', error);
                });
            }
        },

        // Dipanggil sebelum logout: token perangkat dilepas dari akun ini agar akun
        // berikutnya di browser yang sama tidak menerima pesan akun lama.
        unregister: function () {
            return unregisterToken(false);
        }
    };
})();