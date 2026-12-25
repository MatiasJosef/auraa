/* ============================================================
   aura•sites — service worker для push-уведомлений (Web Push)
   Лежит в корне сайта: /sw.js (scope — весь сайт).
   ============================================================ */
'use strict';

self.addEventListener('install', function () {
  self.skipWaiting();
});

self.addEventListener('activate', function (event) {
  event.waitUntil(self.clients.claim());
});

self.addEventListener('push', function (event) {
  var data = {};
  try {
    data = event.data ? event.data.json() : {};
  } catch (e) {
    try {
      data = { title: 'aura•sites', body: event.data ? event.data.text() : '' };
    } catch (e2) {
      data = {};
    }
  }
  if (!data || typeof data !== 'object') {
    data = {};
  }

  var title = data.title || 'aura•sites';
  var options = {
    body: data.body || '',
    icon: data.icon || '/assets/img/icon-192.png',
    badge: data.badge || '/assets/img/favicon-32x32.png',
    tag: data.tag || 'aura',
    renotify: false,
    data: { url: data.url || '/' },
    vibrate: [120, 60, 120]
  };

  event.waitUntil(self.registration.showNotification(title, options));
});

self.addEventListener('notificationclick', function (event) {
  event.notification.close();
  var data = event.notification.data || {};
  var url = data.url || '/';

  event.waitUntil(
    self.clients.matchAll({ type: 'window', includeUncontrolled: true }).then(function (list) {
      for (var i = 0; i < list.length; i++) {
        var c = list[i];
        try {
          if (new URL(c.url).origin === self.location.origin) {
            if ('focus' in c) {
              c.focus();
            }
            if ('navigate' in c && c.url !== url) {
              return c.navigate(url);
            }
            return undefined;
          }
        } catch (e) { /* пробуем следующее окно */ }
      }
      if (self.clients.openWindow) {
        return self.clients.openWindow(url);
      }
      return undefined;
    })
  );
});