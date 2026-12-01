// ==========================================
// API CONFIGURATION
// ==========================================
// Base URL dihitung otomatis dari lokasi halaman, sehingga nama folder
// proyek bebas. Contoh:
//   /chat-app/frontend/chat.html  ->  /chat-app/backend/api
//   /simple-messaging-app/frontend/login.html -> /simple-messaging-app/backend/api
// Frontend dan backend harus berada di host & port yang sama (same-origin)
// agar cookie session ikut terkirim.

const API_BASE_URL =
    window.location.pathname.replace(/\/frontend\/[^/]*$/, '') + '/backend/api';
