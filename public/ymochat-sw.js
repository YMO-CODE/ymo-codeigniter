/*
 * YMO CRM service worker: shows YMOChat alerts (new website visitor, chat
 * message, number shared) even when the CRM is closed, and opens the visitor
 * in YMOChat when the alert is tapped. It does not cache any pages.
 */
self.addEventListener('install', function () { self.skipWaiting(); });
self.addEventListener('activate', function (e) { e.waitUntil(self.clients.claim()); });

self.addEventListener('push', function (e) {
    var d = {};
    try { d = e.data ? e.data.json() : {}; } catch (err) { d = { title: 'YMOChat', body: e.data ? e.data.text() : '' }; }
    var title = d.title || 'YMOChat';
    e.waitUntil(self.registration.showNotification(title, {
        body: d.body || '',
        tag: d.tag || 'ymochat',
        renotify: true,
        icon: '/assets/img/crm-icon-192.png',
        badge: '/assets/img/crm-badge-96.png',
        vibrate: [200, 100, 200],
        data: { url: d.url || '/' }
    }));
});

// Tap on an alert: open its page in the CRM. Links made on another YMO host
// (e.g. a webhook on booking.) are moved onto this CRM host, because a window
// can only be navigated within its own site.
function ymoAlertUrl(raw) {
    var u;
    try { u = new URL(raw || '/', self.location.origin); } catch (err) { return self.location.origin + '/'; }
    if (u.origin === self.location.origin) { return u.href; }
    var path = u.pathname.replace(/^\/admin(?=\/|$)/, '') || '/';
    return self.location.origin + path + u.search + u.hash;
}

self.addEventListener('notificationclick', function (e) {
    e.notification.close();
    var url = ymoAlertUrl(e.notification.data && e.notification.data.url);
    e.waitUntil(self.clients.matchAll({ type: 'window', includeUncontrolled: true }).then(function (list) {
        var mine = list.filter(function (c) { return c.url.indexOf(self.location.origin) === 0; });
        for (var i = 0; i < mine.length; i++) {
            if (mine[i].url === url && 'focus' in mine[i]) { return mine[i].focus(); }
        }
        var c = mine[0];
        if (c && 'navigate' in c) {
            return c.navigate(url).then(function (w) {
                if (w) { return w.focus(); }
                return self.clients.openWindow(url);
            }).catch(function () { return self.clients.openWindow(url); });
        }
        return self.clients.openWindow(url);
    }));
});
