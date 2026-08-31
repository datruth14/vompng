const CACHE = 'vomp-v1';
const STATIC = [
  '/assets/theme.css',
  '/assets/img/logo.png',
  '/assets/img/icon-192.png',
  '/assets/img/icon-512.png',
  '/manifest.json'
];

self.addEventListener('push', (e) => {
  let data = {};
  try {
    data = e.data ? e.data.json() : {};
  } catch (err) {
    try { data = { title: 'vomp', body: e.data ? e.data.text() : '' }; } catch (e2) {}
  }

  const title = data.title || 'New Oso Ahia Post';
  const options = {
    body: data.body || 'A new post just dropped in Oso Ahia.',
    icon: '/assets/img/icon-192.png',
    badge: '/assets/img/icon-192.png',
    data: { clickUrl: data.clickUrl || '/', type: data.type || 'oso_ahia' },
    vibrate: [200, 100, 200, 100, 200],
    requireInteraction: true,
    tag: 'oso-ahia-' + Date.now()
  };

  e.waitUntil(self.registration.showNotification(title, options));
});

self.addEventListener('notificationclick', (e) => {
  const clickUrl = (e.notification.data && e.notification.data.clickUrl) || '/';
  e.notification.close();
  e.waitUntil(
    clients.matchAll({ type: 'window', includeUncontrolled: true }).then((list) => {
      for (const c of list) {
        if ('focus' in c) { c.focus(); c.navigate(clickUrl); return; }
      }
      return clients.openWindow(clickUrl);
    })
  );
});


self.addEventListener('activate', (e) => {
  e.waitUntil(
    caches.keys().then((keys) => Promise.all(keys.map((k) => { if (k !== CACHE) return caches.delete(k); }))).then(() => self.clients.claim())
  );
});

self.addEventListener('fetch', (e) => {
  const { method, url } = e.request;
  const u = new URL(url);

  // Never cache API POSTs or admin endpoints
  if (method === 'POST' || u.pathname.startsWith('/api/') || u.pathname.startsWith('/admin/')) {
    return;
  }

  // Static assets: cache first
  if (STATIC.some((s) => url.endsWith(s)) || /\.(css|js|png|jpg|jpeg|gif|svg|woff2?|ico|webp)$/.test(u.pathname)) {
    e.respondWith(
      caches.match(e.request).then((cached) => cached || fetch(e.request).then((res) => {
        const clone = res.clone();
        caches.open(CACHE).then((c) => c.put(e.request, clone));
        return res;
      }))
    );
    return;
  }

  // Navigation / pages: network first, cache fallback
  if (method === 'GET' && u.origin === self.location.origin) {
    e.respondWith(
      fetch(e.request).then((res) => {
        const clone = res.clone();
        caches.open(CACHE).then((c) => c.put(e.request, clone));
        return res;
      }).catch(() => caches.match(e.request).then((cached) => cached || caches.match('/')))
    );
  }
});
