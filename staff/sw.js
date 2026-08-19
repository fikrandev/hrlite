const CACHE_NAME = 'sims-staff-pwa-v4';
const OFFLINE_FALLBACK = './?page=dashboard';
const PRECACHE = [
  './',
  OFFLINE_FALLBACK,
  '../assets/css/mobile.css'
];

self.addEventListener('install', (event) => {
  event.waitUntil(
    caches.open(CACHE_NAME).then((cache) => cache.addAll(PRECACHE)).catch(() => Promise.resolve())
  );
  self.skipWaiting();
});

self.addEventListener('activate', (event) => {
  event.waitUntil(
    caches.keys().then((keys) =>
      Promise.all(
        keys.map((key) => {
          if (key !== CACHE_NAME && key.indexOf('sims-staff-pwa-') === 0) {
            return caches.delete(key);
          }
          return Promise.resolve();
        })
      )
    )
  );
  self.clients.claim();
});

self.addEventListener('fetch', (event) => {
  if (event.request.method !== 'GET') return;

  const req = event.request;
  const url = new URL(req.url);

  // Skip cross-origin cache handling.
  if (url.origin !== self.location.origin) return;

  // API and manifest/icon endpoints must always stay fresh.
  if (
    url.pathname.includes('/api/') ||
    url.pathname.endsWith('/staff/manifest.php') ||
    url.pathname.endsWith('/staff/pwa_icon.php')
  ) {
    return;
  }

  // Always prefer latest HTML/page content and avoid stale page lock.
  if (req.mode === 'navigate') {
    event.respondWith(
      fetch(req, { cache: 'no-store' }).catch(() =>
        caches.match(OFFLINE_FALLBACK).then((fallback) => fallback || Response.error())
      )
    );
    return;
  }

  // Static assets: cache-first with background refresh.
  if (['style', 'script', 'image', 'font'].includes(req.destination)) {
    event.respondWith(
      caches.match(req).then((cached) => {
        const fetchPromise = fetch(req)
          .then((response) => {
            const cloned = response.clone();
            caches.open(CACHE_NAME).then((cache) => cache.put(req, cloned)).catch(() => {});
            return response;
          })
          .catch(() => cached);

        return cached || fetchPromise;
      })
    );
  }
});

// Handle Push Events
self.addEventListener('push', function(event) {
  if (event.data) {
    try {
      const data = event.data.json();
      const title = data.title || 'SIMS Notification';
      const options = {
        body: data.body || 'Anda mendapat notifikasi baru',
        icon: data.icon || './tmp_icon192.png',
        badge: data.badge || './tmp_icon192.png',
        vibrate: [100, 50, 100],
        data: {
          url: data.url || './?page=dashboard'
        }
      };
      event.waitUntil(self.registration.showNotification(title, options));
    } catch (e) {
      // Fallback if data is not JSON
      const textData = event.data.text();
      event.waitUntil(self.registration.showNotification('SIMS', {
        body: textData,
        icon: './tmp_icon192.png'
      }));
    }
  }
});

// Handle Notification Clicks
self.addEventListener('notificationclick', function(event) {
  event.notification.close();
  event.waitUntil(
    clients.matchAll({ type: 'window' }).then(windowClients => {
      // Check if there is already a window/tab open with the target URL
      for (var i = 0; i < windowClients.length; i++) {
        var client = windowClients[i];
        if (client.url.includes('/staff/') && 'focus' in client) {
          return client.focus();
        }
      }
      // If no window is open, open a new one
      if (clients.openWindow) {
        const urlToOpen = event.notification.data.url || './?page=dashboard';
        return clients.openWindow(urlToOpen);
      }
    })
  );
});
