/* DEV-B TV service worker (scope /tv/). The player decides what is cached; this only serves it back when the server is away. */
var SHELL = 'tv-shell';
var MEDIA = 'tv-media';

self.addEventListener('install', function () { self.skipWaiting(); });
self.addEventListener('activate', function (event) { event.waitUntil(self.clients.claim()); });

self.addEventListener('fetch', function (event) {
    var url = new URL(event.request.url);
    if (url.origin !== self.location.origin || event.request.method !== 'GET') { return; }
    if (url.pathname.indexOf('/tv/media/') === 0) { event.respondWith(media(event.request, url.pathname)); return; }
    if (url.pathname === '/tv/leitor' && event.request.mode === 'navigate') { event.respondWith(shell(event.request)); }
});

/*
 * Player page: always from the server when it answers; the last good copy lets the TV restart without it, also when only
 * the HTTPS proxy answers (502/503 while the application is stopped).
 */
function shell(request) {
    return fetch(request).then(function (response) {
        if (response.type === 'opaqueredirect' || response.redirected) {
            return caches['delete'](SHELL).then(function () { return response; });
        }
        if (response.ok) {
            var copy = response.clone();
            caches.open(SHELL).then(function (cache) { cache.put('/tv/leitor', copy); });
            return response;
        }
        return response.status >= 500 ? saved(response) : response;
    }, function () { return saved(Response.error()); });
}

function saved(otherwise) {
    return caches.open(SHELL).then(function (cache) { return cache.match('/tv/leitor'); }).then(function (hit) { return hit || otherwise; });
}

/* Files of the publication in play; answers byte ranges too, as video elements ask for them. */
function media(request, path) {
    return caches.open(MEDIA).then(function (cache) { return cache.match(path); }).then(function (hit) {
        if (!hit) { return fetch(request); }
        var range = request.headers.get('Range');
        var match = range && /^bytes=(\d*)-(\d*)$/.exec(range);
        if (!match) { return hit; }
        return hit.blob().then(function (blob) {
            var start = match[1] === '' ? Math.max(0, blob.size - Number(match[2])) : Number(match[1]);
            var end = match[1] !== '' && match[2] !== '' ? Math.min(Number(match[2]), blob.size - 1) : blob.size - 1;
            if (start >= blob.size || start > end) {
                return new Response(null, {status: 416, headers: {'Content-Range': 'bytes */' + blob.size}});
            }
            return new Response(blob.slice(start, end + 1), {status: 206, headers: {
                'Content-Type': hit.headers.get('Content-Type') || 'application/octet-stream',
                'Content-Range': 'bytes ' + start + '-' + end + '/' + blob.size,
                'Content-Length': String(end - start + 1), 'Accept-Ranges': 'bytes'
            }});
        });
    });
}
