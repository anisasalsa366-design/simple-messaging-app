// ==========================================
// PWA: pendaftaran service worker
// ==========================================
// Service worker butuh HTTPS atau localhost. Jika tidak didukung, aplikasi tetap
// berjalan seperti website biasa.

if ('serviceWorker' in navigator) {
    window.addEventListener('load', function () {
        navigator.serviceWorker.register('sw.js').catch(function (error) {
            console.warn('Service worker gagal didaftarkan:', error);
        });
    });
}
