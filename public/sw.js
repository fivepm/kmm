'use strict';

// Service worker minimal hanya untuk dukungan instalasi PWA.
// Tidak men-cache halaman HTML, API, atau respons terautentikasi yang memuat data pribadi.
self.addEventListener('install', function (event) {
  event.waitUntil(self.skipWaiting());
});

self.addEventListener('activate', function (event) {
  event.waitUntil(self.clients.claim());
});

self.addEventListener('fetch', function (event) {
  // Biarkan seluruh permintaan langsung ke jaringan (network-only).
  return;
});
