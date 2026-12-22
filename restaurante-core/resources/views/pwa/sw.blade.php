// MVL-D service worker. It keeps only the versioned layout files of this build; pages, data and submissions always go
// to the restaurant server. Without the server, a navigation shows a page saying that nothing done now is recorded.
const CACHE = @json($cache);
const PREFIX = @json($prefix);
const ASSETS = @json($assets);

const offlinePage = () => {
    const staff = new URL(self.registration.scope).pathname.startsWith('/mvl');
    const text = staff
        ? 'Nada do que fizer agora fica registado. O que enviou antes de a ligação cair pode ou não ter chegado: confirme no ecrã quando a ligação voltar.'
        : 'Não é possível ver o menu nem enviar pedidos agora. Se precisar, chame o garçom pessoalmente.';
    return '<!doctype html><html lang="pt-MZ"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">'
        + '<title>Sem ligação</title><style>body{font-family:Roboto,system-ui,-apple-system,"Segoe UI",sans-serif;color:#333;background:#ebf1f6;margin:0}'
        + 'header{background:#06687c;color:#fff;font-size:1.25rem;line-height:3.5rem;padding:0 1.25rem}main{background:#fff;border:1px solid #dbe4eb;border-radius:.2rem;margin:1.25rem auto;padding:1.5rem 1.25rem;max-width:32rem;width:calc(100% - 5rem);text-align:center}'
        + 'h1{font-size:1.25rem;margin:0 0 .75rem}p{line-height:1.5;margin:0 0 1.25rem}button{font:inherit;font-weight:700;width:100%;padding:.85rem 1.1rem;border-radius:.3rem;border:0;background:#1199f3;color:#fff}</style></head>'
        + '<body><header>' + (staff ? 'Mesas' : 'Menu da mesa') + '</header><main><h1>Sem ligação ao servidor do restaurante</h1><p>' + text + '</p>'
        + '<button type="button" onclick="location.reload()">Tentar de novo</button></main></body></html>';
};

self.addEventListener('install', (event) => {
    event.waitUntil(caches.open(CACHE).then((cache) => cache.addAll(ASSETS)).then(() => self.skipWaiting()));
});

self.addEventListener('activate', (event) => {
    event.waitUntil(caches.keys()
        .then((keys) => Promise.all(keys.filter((key) => key.startsWith(PREFIX) && key !== CACHE).map((key) => caches.delete(key))))
        .then(() => self.clients.claim()));
});

self.addEventListener('message', (event) => {
    if (event.data === 'clear-caches') {
        event.waitUntil(caches.keys().then((keys) => Promise.all(keys.filter((key) => key.startsWith(PREFIX)).map((key) => caches.delete(key)))));
    }
});

self.addEventListener('fetch', (event) => {
    const request = event.request;
    if (request.method !== 'GET') return;
    const url = new URL(request.url);
    if (url.origin !== self.location.origin) return;
    if (url.pathname.startsWith('/build/') || url.pathname.startsWith('/icons/')) {
        event.respondWith(caches.match(request).then((cached) => cached || fetch(request)));
        return;
    }
    if (request.mode === 'navigate') {
        event.respondWith(fetch(request).catch(() => new Response(offlinePage(), {
            status: 503,
            headers: { 'Content-Type': 'text/html; charset=utf-8', 'Cache-Control': 'no-store' },
        })));
    }
});
