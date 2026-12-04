# Serene Messaging - Simple Messaging App

Aplikasi pesan sederhana berbasis web untuk Praktikum Pemrograman Berbasis Platform (CPK 2, 3, dan 4).
Frontend dan backend dipisahkan dan berkomunikasi lewat REST API (JSON) menggunakan `fetch`.

## Teknologi
- Frontend: HTML, CSS murni, JavaScript native (tanpa library/framework)
- Backend: PHP native 8.4 (PDO), tanpa framework
- Database: MariaDB 10+
- Pengujian API: RapidAPI / Postman

## Struktur Proyek
```
backend/            API PHP (index.php, routes/, Controllers/, models/, lib/, bootstrap/)
frontend/           login.html, register.html, chat.html, css/, js/
docs/work-log.md    Catatan durasi pengerjaan harian
backup.sql          Dump database terakhir (skema + tabel kosong)
backend/storage/    Foto profil (profiles/) - tidak di-commit; gambar chat disimpan di database
```

## Cara Menjalankan (Laragon / Apache)
1. **Clone** repositori ke folder web server, mis. `C:\laragon\www\`:
   ```bash
   git clone https://github.com/anisasalsa366-design/simple-messaging-app.git
   ```
2. **Import database** (otomatis membuat database `chat-app`):
   ```bash
   mysql -u root < backup.sql
   ```
   (atau lewat HeidiSQL: *File → Run SQL file → backup.sql*)
3. **Atur konfigurasi**: salin `backend/.env.example` menjadi `backend/.env`, lalu sesuaikan `DB_USER` / `DB_PASS`.
4. **Pastikan Apache `mod_rewrite` aktif** (default di Laragon) dan PHP versi 8.4.
5. **Buka aplikasi** di browser (Chrome / Firefox), sesuaikan host & port dengan Laragon Anda:
   - `http://localhost/<nama-folder>/frontend/login.html`
   - atau virtual host otomatis Laragon: `http://<nama-folder>.test/frontend/login.html`
6. Buka halaman **Register**, buat akun, lalu **Sign In**.

> Frontend dan backend harus diakses dari host & port yang sama (same-origin) agar cookie session terkirim.
> Alamat API dihitung otomatis dari lokasi halaman (`frontend/js/config.js`), jadi nama folder bebas.

## ID Pengguna
Setiap pengguna memiliki ID **UUID v7** hasil generasi aplikasi (`backend/lib/Uuid.php`), bukan `AUTO_INCREMENT`, sehingga tidak bisa ditebak.

## Endpoint API (base: `/backend/api`)
Semua response berformat JSON: `{ "status": 200, "message": "...", "data": ... }`

| Method | Endpoint | Keterangan | Status sukses | Status gagal |
|---|---|---|---|---|
| GET | `/health` | Cek API & koneksi database | 200 | 500 |
| POST | `/users` | Registrasi (`name`, `phone`, `password`, `profile_picture` = file gambar, opsional; JSON atau multipart) | 201 | 400, 409, 413, 415, 422 |
| POST | `/login` | Login (`phone`, `password`) | 200 | 401, 422 |
| GET | `/me` | Cek session login | 200 | 401 |
| POST | `/logout` | Logout | 200 | — |
| DELETE | `/users/me` | Hapus akun sendiri (`password` untuk konfirmasi) | 200 | 401, 403, 422 |
| GET | `/contacts` | Daftar kontak milik pengguna | 200 | 401 |
| POST | `/contacts` | Tambah kontak (`contact_name`, `phone`); nomor harus milik pengguna terdaftar | 201 | 401, 404, 409, 422 |
| PUT | `/contacts/{id}` | Ubah kontak (nomor baru juga diverifikasi) | 200 | 401, 404, 409, 422 |
| DELETE | `/contacts/{id}` | Hapus kontak | 200 | 401, 404 |
| POST | `/chat/messages` | Kirim pesan teks (`contact_id`, `message`, maks. 2000 karakter) | 201 | 400, 401, 404, 422 |
| GET | `/chat/messages?contact_id=1[&after_id=10]` | Riwayat percakapan; `after_id` = hanya pesan yang lebih baru (untuk polling) | 200 | 401, 404, 422 |
| GET | `/chat/images/{id}` | Menampilkan gambar pesan dari database (hanya pengirim/penerima) | 200 | 401, 404 |
| POST | `/chat/image` | Kirim gambar (multipart: `contact_id`, `image`, `message` opsional) | 201 | 400, 401, 404, 413, 415 |
| POST | `/notifications/token` | Simpan token notifikasi perangkat (`token`) | 200 | 400, 401, 422 |
| DELETE | `/notifications/token` | Hapus token notifikasi perangkat ini (`token`) | 200 | 400, 401, 422 |
| POST | `/notifications/test` | Kirim notifikasi contoh ke semua perangkat akun ini (simulasi) | 200 | 401, 404, 502, 503 |

## PWA (Kriteria 6)
Aplikasi dapat dipasang seperti aplikasi native (Chrome/Edge: ikon **Install** di address bar, atau menu ⋮ → *Install Serene*). File terkait di `frontend/`: `manifest.webmanifest`, `icons/`, `sw.js` (service worker), `offline.html`, `js/pwa.js`.
- Butuh **HTTPS atau `localhost`** (Laragon dengan `http://localhost` sudah cukup).
- Yang di-cache hanya file tampilan; **permintaan API tidak pernah di-cache**. Tanpa internet, halaman yang belum pernah dibuka menampilkan `offline.html`.
- Cara cek: Chrome DevTools → tab **Application** → *Manifest* dan *Service Workers*, atau Lighthouse.
- Setelah mengubah `sw.js`, naikkan `CACHE_VERSION` di dalamnya.

## Notifikasi Firebase (Kriteria 6, opsional untuk dijalankan)
Tanpa langkah ini aplikasi tetap berjalan normal; hanya tombol bel (🔔) yang tidak tampil.
1. Buat proyek di [console.firebase.google.com](https://console.firebase.google.com) (paket gratis), lalu tambahkan **Web app**.
2. Isi `frontend/firebase-config.js` dengan `apiKey`, `authDomain`, `projectId`, `messagingSenderId`, `appId` (Project settings → General) dan `FIREBASE_VAPID_KEY` (Project settings → Cloud Messaging → *Web Push certificates* → Generate key pair). Nilai ini bukan rahasia.
3. Unduh **service account**: Project settings → Service accounts → *Generate new private key*. Simpan sebagai `backend/secrets/firebase-service-account.json`. **File ini rahasia** (sudah di-`.gitignore` dan folder diblokir `.htaccess`); jangan di-commit.
4. Pastikan tabel `device_tokens` ada (impor `backup.sql`, atau jalankan `docs/migration-device-tokens.sql` bila database sudah berisi).
5. Buka aplikasi lewat `http://localhost/...`, login, klik bel 🔔 → izinkan notifikasi. Klik ✉ untuk mengirim notifikasi uji. Notifikasi pesan masuk muncul saat tab tidak sedang dilihat (atau ditutup).

Alur: `pengirim → POST /chat/messages → backend (Notifier) → FCM → browser penerima → sw.js menampilkan notifikasi`. Backend tidak butuh Composer: token OAuth2 dibuat sendiri dengan JWT RS256 (`openssl`), library Firebase JS SDK dipakai di sisi browser. Keputusan lengkap: [docs/architecture-decisions.md](docs/architecture-decisions.md) bagian 3.12–3.14.

## Aturan Validasi (Kriteria 3)
| Kolom | Aturan | Status jika melanggar |
|---|---|---|
| Nama (registrasi, kontak) | Tidak boleh mengandung angka; hanya huruf, spasi, `.`, `'`, `-` | 422 |
| Nomor HP | Tidak boleh mengandung huruf; 8–15 digit, boleh diawali `+` (spasi dan `-` diabaikan) | 422 |
| Foto profil / gambar chat | Hanya JPG, PNG, GIF, WEBP (isi file diperiksa, bukan ekstensi); maks. 5 MB | 415 (bukan gambar), 413 (terlalu besar) |
| Nomor kontak | Harus milik pengguna terdaftar dan bukan nomor sendiri | 404 / 422 |

Status lain: 400 body tidak valid, 401 belum login, 403 password salah, 404 tidak ditemukan, 409 data sudah ada, 500 kesalahan server.

## Cara Menguji Chat Antar-Pengguna
1. Buka dua browser berbeda (atau satu biasa + satu incognito).
2. Daftarkan dan login dua akun, misalnya Alice dan Bob.
3. **Kedua pengguna harus saling menambahkan sebagai kontak** (nomor lawan harus sudah terdaftar).
4. Pilih kontak, lalu kirim pesan atau gambar. Pesan masuk muncul otomatis dalam ±3 detik (polling).

> Catatan: batas upload PHP (`upload_max_filesize`, `post_max_size` di `php.ini`) sebaiknya minimal 6M agar batas 5 MB aplikasi berlaku.

## Status Pengerjaan
- [x] Kriteria 1 — Syarat pengumpulan & integritas proyek
- [x] Kriteria 2 — Penerapan materi dasar (fetch + JSON, registrasi/login/hapus akun, CRUD kontak)
- [x] Kriteria 3 — Pesan antar-pengguna & validasi semantik
- [x] Kriteria 4 — Generated unique ID (UUID v7), dokumentasi arsitektur, transparansi AI
- [x] Kriteria 5 — Eager loading (tanpa JOIN), lazy loading gambar, pencegahan race condition (GET_LOCK + FOR UPDATE)
- [x] Kriteria 6 — PWA (manifest, service worker, offline) & Firebase Cloud Messaging

## Dokumentasi
- [Keputusan Arsitektur](docs/architecture-decisions.md) — alur pengerjaan, kesulitan, alasan memilih solusi, keamanan
- [Laporan Penggunaan AI](docs/ai-report.md) — persentase, prompt kunci, evaluasi kode hasil AI
- [Catatan Durasi Harian](docs/work-log.md)

## Deklarasi Penggunaan Generative AI
Estimasi keterlibatan AI (Claude): **±85%**. Rincian, contoh prompt kunci, dan evaluasi kode ada di [docs/ai-report.md](docs/ai-report.md).

## Developer
Anisa Salsa Faradila (240602055)
