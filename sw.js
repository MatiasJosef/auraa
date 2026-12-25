/* ============================================================
   aura•sites — service worker для push-уведомлений (Web Push)
   Лежит в корне сайта: /sw.js (scope — весь сайт).
   Типы событий: buy 🔥 · hot ⚡ · lead 🔔 · msg 💬 · vk 🤖 · warn ⚠️ · test ✦
   ============================================================ */
'use strict';

var TYPES = {
  buy:  { emoji: '🔥', icon: '/assets/img/push/buy.png',  badge: '/assets/img/push/badge-buy.png',  urgent: true  },
  hot:  { emoji: '⚡', icon: '/assets/img/push/hot.png',  badge: '/assets/img/push/badge-hot.png',  urgent: true  },
  lead: { emoji: '🔔', icon: '/assets/img/push/lead.png', badge: '/assets/img/push/badge-lead.png', urgent: false },
  msg:  { emoji: '💬', icon: '/assets/img/push/msg.png',  badge: '/assets/img/push/badge-msg.png',  urgent: false },
  vk:   { emoji: '🤖', icon: '/assets/img/push/vk.png',   badge: '/assets/img/push/badge-vk.png',   urgent: false },
  warn: { emoji: '⚠️', icon: '/assets/img/push/warn.png', badge: '/assets/img/push/badge-warn.png', urgent: true  },
  test: { emoji: '✦',  icon: '/assets/img/icon-192.png',  badge: '/assets/img/push/badge-aura.png', urgent: false }
};
var FALLBACK = { emoji: '✦', icon: '/assets/img/icon-192.png', badge: '/assets/img/push/badge-aura.png', urgent: false };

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
  if (!data || typeof data !== 'object') data = {};

  var type = TYPES[data.type] ? data.type : '';
  var meta = type ? TYPES[type] : FALLBACK;

  var title = data.title || 'aura•sites';
  // Значок-эмодзи перед заголовком (если сервер его ещё не добавил).
  if (!/^[^A-Za-zА-Яа-яЁё0-9]/.test(title)) {
    title = meta.emoji + ' ' + title;
  }

  var urgent = data.urgent === true || meta.urgent;

  var options = {
    body: data.body || '',
    icon: data.icon || meta.icon,
    badge: data.badge || meta.badge,
    tag: data.tag || ('aura-' + (type || 'info')),
    renotify: true,
    timestamp: Date.now(),
    requireInteraction: urgent,
    silent: false,
    data: { url: data.url || '/', type: type },
    vibrate: urgent ? [140, 80, 140, 80, 200] : [120, 60, 120],
    actions: [{ action: 'open', title: 'Открыть' }]
  };

  event.waitUntil(self.registration.showNotification(title, options));
});

function openTarget(event) {
  var data = event.notification.data || {};
  var url = data.url || '/';

  return self.clients.matchAll({ type: 'window', includeUncontrolled: true }).then(function (list) {
    for (var i = 0; i < list.length; i++) {
      var c = list[i];
      try {
        if (new URL(c.url).origin === self.location.origin) {
          if ('focus' in c) c.focus();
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
  });
}

self.addEventListener('notificationclick', function (event) {
  event.notification.close();
  event.waitUntil(openTarget(event));
});
