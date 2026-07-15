/**
 * LA GÓTICA - Service Worker
 * Cachea assets estáticos para funcionamiento offline
 */

const CACHE_NAME = 'lagotica-v1';

// Archivos a cachear inicialmente
const ASSETS_TO_CACHE = [
    '/',
    '/index.html',
    '/assets/css/main.css',
    '/assets/css/components.css',
    '/assets/css/responsive.css',
    '/assets/js/app.js',
    '/assets/js/api.js',
    '/assets/js/db.js',
    '/assets/js/sync.js',
    '/assets/js/utils.js',
    '/assets/js/components/auth.js',
    '/assets/js/components/dashboard.js',
    '/assets/js/components/collectors.js',
    '/assets/js/components/clients.js',
    '/assets/js/components/loan-cards.js',
    '/assets/js/components/payments.js',
    '/assets/js/components/reports.js',
    '/manifest.json'
];

// ============================================================
// INSTALACIÓN - Cachear assets iniciales
// ============================================================
self.addEventListener('install', (event) => {
    event.waitUntil(
        caches.open(CACHE_NAME)
            .then((cache) => {
                console.log('[SW] Cacheando assets iniciales');
                return cache.addAll(ASSETS_TO_CACHE);
            })
            .then(() => {
                console.log('[SW] Instalación completada');
                return self.skipWaiting();
            })
            .catch((error) => {
                console.error('[SW] Error en instalación:', error);
            })
    );
});

// ============================================================
// ACTIVACIÓN - Limpiar caches antiguos
// ============================================================
self.addEventListener('activate', (event) => {
    event.waitUntil(
        caches.keys().then((cacheNames) => {
            return Promise.all(
                cacheNames.map((cacheName) => {
                    if (cacheName !== CACHE_NAME) {
                        console.log('[SW] Eliminando cache antiguo:', cacheName);
                        return caches.delete(cacheName);
                    }
                })
            );
        }).then(() => {
            console.log('[SW] Activación completada');
            return self.clients.claim();
        })
    );
});

// ============================================================
// ESTRATEGIA: Cache First para assets, Network First para API
// ============================================================
self.addEventListener('fetch', (event) => {
    const requestUrl = new URL(event.request.url);
    
    // Para peticiones API: Network First, fallback a cache
    if (requestUrl.pathname.startsWith('/api/')) {
        event.respondWith(networkFirst(event.request));
        return;
    }
    
    // Para assets estáticos: Cache First
    event.respondWith(cacheFirst(event.request));
});

// ============================================================
// ESTRATEGIA: Cache First
// ============================================================
async function cacheFirst(request) {
    const cachedResponse = await caches.match(request);
    if (cachedResponse) {
        return cachedResponse;
    }
    
    try {
        const networkResponse = await fetch(request);
        if (networkResponse && networkResponse.status === 200) {
            const cache = await caches.open(CACHE_NAME);
            cache.put(request, networkResponse.clone());
        }
        return networkResponse;
    } catch (error) {
        console.error('[SW] Error fetching:', request.url, error);
        return new Response('Offline', { status: 503 });
    }
}

// ============================================================
// ESTRATEGIA: Network First (para API)
// ============================================================
async function networkFirst(request) {
    try {
        const networkResponse = await fetch(request);
        if (networkResponse && networkResponse.status === 200) {
            const cache = await caches.open(CACHE_NAME);
            cache.put(request, networkResponse.clone());
        }
        return networkResponse;
    } catch (error) {
        const cachedResponse = await caches.match(request);
        if (cachedResponse) {
            return cachedResponse;
        }
        return new Response(
            JSON.stringify({ error: 'Sin conexión', offline: true }),
            { status: 503, headers: { 'Content-Type': 'application/json' } }
        );
    }
}
