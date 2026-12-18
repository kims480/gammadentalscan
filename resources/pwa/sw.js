/* Gamma Dental Scan - service worker (Ph3).
 *
 * What it does:
 *  - keeps the app's own files (js, css, fonts, images) so the dashboard opens without a connection;
 *  - when the page itself cannot be fetched, serves the last page it saw (the app is one single page);
 *  - when an API read (GET /api/...) fails, answers with the last copy of it, kept per signed-in user;
 *  - NEVER stores or replays changes (POST/PUT/DELETE): writing needs the server (online, or the clinic server).
 * Cached API data is deleted when the user signs out. Bump VERSION to drop every old cache.
 */
const VERSION = 'v1';
const STATIC = 'gds-static-' + VERSION;
const PAGES = 'gds-pages-' + VERSION;
const API = 'gds-api-' + VERSION;
const SHELL_KEY = '/dashboard/__shell';
const NETWORK_WAIT_MS = 6000;
const MAX_API_BYTES = 6 * 1024 * 1024;      // API answers
const MAX_STATIC_BYTES = 60 * 1024 * 1024;  // the app bundle itself (a development build is ~13 MB)

// never touched by the worker: sign-in/out, the sync machinery, file transfer, live status
const BYPASS = /^\/(api\/(login|logout|register|forgot|reset|sync\/|clinic-files\/)|files-gateway|broadcasting)/;
const STATIC_PATH = /^\/(js|css|fonts|images|landing|vendor|build)\/|\.(png|jpe?g|gif|svg|webp|ico|woff2?|ttf|eot)$/i;

self.addEventListener('install', (e) => {
  self.skipWaiting();
});

self.addEventListener('activate', (e) => {
  e.waitUntil((async () => {
    const keep = [STATIC, PAGES, API];
    for (const k of await caches.keys()) {
      if (k.startsWith('gds-') && !keep.includes(k)) await caches.delete(k);
    }
    await self.clients.claim();
  })());
});

self.addEventListener('message', (e) => {
  if (e.data && e.data.type === 'CLEAR_USER_DATA') e.waitUntil(Promise.all([caches.delete(API), caches.delete(PAGES)]));
});

function withTimeout(promise, ms) {
  return new Promise((resolve, reject) => {
    const t = setTimeout(() => reject(new Error('timeout')), ms);
    promise.then((r) => { clearTimeout(t); resolve(r); }, (err) => { clearTimeout(t); reject(err); });
  });
}

async function tokenKey(request) {
  const auth = request.headers.get('Authorization') || '';
  if (!auth) return 'anon';
  const buf = await crypto.subtle.digest('SHA-256', new TextEncoder().encode(auth));
  return Array.from(new Uint8Array(buf)).slice(0, 8).map((b) => b.toString(16).padStart(2, '0')).join('');
}

async function notifyClients(message) {
  for (const c of await self.clients.matchAll({ type: 'window' })) c.postMessage(message);
}

// store a copy; a full disk or an interrupted download must never break the page, only skip the copy
function store(event, cache, key, response) {
  event.waitUntil(cache.put(key, response).catch((err) => notifyClients({ type: 'cache-error', url: String(key.url || key), error: String(err) })));
}

function small(response, max) {
  const len = Number(response.headers.get('Content-Length') || 0);
  return len <= max;
}

async function apiGet(event) {
  const request = event.request;
  const url = new URL(request.url);
  const key = new Request(url.origin + url.pathname + url.search + (url.search ? '&' : '?') + '__u=' + (await tokenKey(request)));
  const cache = await caches.open(API);
  try {
    const res = await withTimeout(fetch(request), NETWORK_WAIT_MS);
    if (res.ok && small(res, MAX_API_BYTES) && (res.headers.get('Content-Type') || '').includes('json')) {
      store(event, cache, key, res.clone());
    }
    return res;
  } catch (err) {
    const hit = await cache.match(key);
    if (hit) {
      notifyClients({ type: 'served-from-cache', url: url.pathname });
      const headers = new Headers(hit.headers);
      headers.set('X-GDS-From-Cache', '1');
      return new Response(await hit.blob(), { status: hit.status, statusText: hit.statusText, headers });
    }
    throw err;
  }
}

async function navigate(event) {
  const cache = await caches.open(PAGES);
  try {
    const res = await withTimeout(fetch(event.request), NETWORK_WAIT_MS);
    if (res.ok && (res.headers.get('Content-Type') || '').includes('text/html')) {
      store(event, cache, new Request(self.location.origin + SHELL_KEY), res.clone());
    }
    return res;
  } catch (err) {
    const shell = await cache.match(new Request(self.location.origin + SHELL_KEY));
    if (shell) return shell;
    return new Response('<!doctype html><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Offline</title>' +
      '<body style="font-family:system-ui;text-align:center;padding:12vh 1rem"><h2>You are offline</h2>' +
      '<p>This page was not saved yet. Reconnect and open it once, then it will be available offline.</p>' +
      '<button onclick="location.reload()" style="padding:.6rem 1.2rem">Try again</button></body>',
      { status: 503, headers: { 'Content-Type': 'text/html; charset=utf-8' } });
  }
}

async function staticAsset(event) {
  const cache = await caches.open(STATIC);
  const hit = await cache.match(event.request);
  const versioned = new URL(event.request.url).searchParams.has('v');
  // The copy is fetched separately from the one the page gets: splitting one large download between the page
  // and the cache can fail half-way (a failed copy only means "not available offline yet", never a broken page).
  const keep = () => event.waitUntil(cache.add(event.request).catch((err) => notifyClients({ type: 'cache-error', url: event.request.url, error: String(err) })));
  if (hit) {
    if (!versioned) keep(); // unversioned file: serve the saved copy now, refresh it quietly
    return hit;
  }
  keep();
  return fetch(event.request);
}

self.addEventListener('fetch', (event) => {
  const req = event.request;
  if (req.method !== 'GET') return;                      // writes are never cached or queued
  const url = new URL(req.url);
  if (url.origin !== self.location.origin) return;       // other sites (Google, maps...) untouched
  if (req.headers.has('range')) return;                  // large file streaming
  if (BYPASS.test(url.pathname)) return;

  if (url.pathname.startsWith('/api/')) {
    event.respondWith(apiGet(event));
  } else if (req.mode === 'navigate' && url.pathname.startsWith('/dashboard')) {
    event.respondWith(navigate(event));
  } else if (STATIC_PATH.test(url.pathname)) {
    event.respondWith(staticAsset(event));
  }
});
