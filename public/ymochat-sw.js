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

// The page to open is also kept for 60 s in a small cache: on iPhone the installed app can
// start on its home page instead of the alert's page, and the page then moves itself there.
function ymoKeepPending(url) {
    return caches.open('ymo-pending').then(function (c) {
        return c.put('/__ymo_pending', new Response(JSON.stringify({ url: url, at: Date.now() }), { headers: { 'Content-Type': 'application/json' } }));
    }).catch(function () {});
}

self.addEventListener('notificationclick', function (e) {
    e.notification.close();
    var url = ymoAlertUrl(e.notification.data && e.notification.data.url);
    e.waitUntil(ymoKeepPending(url).then(function () {
        return self.clients.matchAll({ type: 'window', includeUncontrolled: true });
    }).then(function (list) {
        var mine = list.filter(function (c) { return c.url.indexOf(self.location.origin) === 0; });
        for (var i = 0; i < mine.length; i++) {
            if (mine[i].url === url && 'focus' in mine[i]) { return mine[i].focus(); }
        }
        var c = mine[0];
        if (c) {
            // Bring the open CRM forward and tell it which page to open. Client.navigate() is not
            // reliable on iPhone (it can resolve without moving), so the page does the move itself.
            var focus = ('focus' in c) ? c.focus().catch(function () { return c; }) : Promise.resolve(c);
            return focus.then(function (w) {
                (w || c).postMessage({ type: 'ymo-open', url: url });
            });
        }
        return self.clients.openWindow(url);
    }));
});
