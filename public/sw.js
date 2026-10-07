// Service worker Guyub: membuat layar petugas ronda tetap bisa dibuka tanpa sinyal (PRD F-13).
//
// - Halaman petugas (/{slug}/ronda, /ronda/hadir, /ronda/input, /ronda/serah, /ronda/selesai): jaringan dulu; bila gagal, pakai
//   salinan terakhir. Salinan itu memuat daftar rumah malam tersebut.
// - File hasil build (/build/assets/...): namanya berubah tiap build, jadi aman disimpan selamanya.
// - Selain itu tidak disentuh: halaman bendahara, admin, dan semua kiriman data selalu lewat jaringan.
//
// Ubah VERSION bila aturan di file ini berubah, supaya simpanan lama dibuang.
const VERSION = 'v2';
const PAGES = `guyub-pages-${VERSION}`;
const ASSETS = `guyub-assets-${VERSION}`;
const PATROL_PAGE = /^\/[a-z0-9]+(?:-[a-z0-9]+)*\/ronda(?:\/(?:hadir|input|serah|selesai))?\/?$/;

self.addEventListener('install', () => self.skipWaiting());

self.addEventListener('activate', (event) => {
    event.waitUntil(
        (async () => {
            const names = await caches.keys();

            await Promise.all(names.filter((name) => name.startsWith('guyub-') && ![PAGES, ASSETS].includes(name)).map((name) => caches.delete(name)));
            await self.clients.claim();
        })(),
    );
});

function isPage(response) {
    return response.ok && !response.redirected && (response.headers.get('content-type') ?? '').includes('text/html');
}

async function pageFromNetworkFirst(request) {
    const cache = await caches.open(PAGES);

    try {
        const response = await fetch(request);

        // Hanya halaman utuh yang disimpan; pengalihan ke login tidak.
        if (isPage(response)) {
            await cache.put(request.url, response.clone());
        }

        return response;
    } catch (error) {
        const cached = await cache.match(request.url);

        if (cached) {
            return cached;
        }

        throw error;
    }
}

async function assetFromCacheFirst(request) {
    const cache = await caches.open(ASSETS);
    const cached = await cache.match(request.url);

    if (cached) {
        return cached;
    }

    const response = await fetch(request);

    if (response.ok) {
        await cache.put(request.url, response.clone());
    }

    return response;
}

self.addEventListener('fetch', (event) => {
    const { request } = event;
    const url = new URL(request.url);

    if (request.method !== 'GET' || url.origin !== self.location.origin) {
        return;
    }

    if (url.pathname.startsWith('/build/assets/') || url.pathname.startsWith('/icons/')) {
        event.respondWith(assetFromCacheFirst(request));

        return;
    }

    // Hanya pemuatan halaman penuh; perpindahan halaman oleh aplikasi (X-Inertia) tetap lewat jaringan.
    if (request.mode === 'navigate' && PATROL_PAGE.test(url.pathname)) {
        event.respondWith(pageFromNetworkFirst(request));
    }
});

/** Simpan semua file hasil build, supaya bagian layar yang belum pernah dibuka pun tersedia tanpa sinyal. */
async function cacheBuild() {
    const response = await fetch('/build/manifest.json', { cache: 'no-store' });

    if (!response.ok) {
        return;
    }

    const manifest = await response.json();
    const files = new Set();

    for (const chunk of Object.values(manifest)) {
        for (const file of [chunk.file, ...(chunk.css ?? []), ...(chunk.assets ?? [])]) {
            if (file) {
                files.add(new URL(`/build/${file}`, self.location.origin).href);
            }
        }
    }

    const cache = await caches.open(ASSETS);
    const stored = new Set((await cache.keys()).map((request) => request.url));

    await Promise.all([...files].filter((file) => !stored.has(file)).map((file) => cache.add(file).catch(() => null)));

    // File dari build lama dibuang; halaman yang tersimpan diperbarui tepat setelah ini.
    await Promise.all([...stored].filter((file) => file.includes('/build/assets/') && !files.has(file)).map((file) => cache.delete(file)));
}

/** Simpan salinan halaman petugas yang sedang terbuka. */
async function cachePage(url) {
    const target = new URL(url, self.location.origin);

    if (target.origin !== self.location.origin || !PATROL_PAGE.test(target.pathname)) {
        return;
    }

    const response = await fetch(target.href, { credentials: 'same-origin', headers: { Accept: 'text/html' } });

    if (isPage(response)) {
        await (await caches.open(PAGES)).put(target.href, response);
    }
}

self.addEventListener('message', (event) => {
    const { type, urls } = event.data ?? {};

    if (type === 'prepare-offline') {
        // Urutan penting: file build dulu, baru halaman-halaman yang merujuknya.
        event.waitUntil(
            cacheBuild()
                .then(() => Promise.all((Array.isArray(urls) ? urls : []).map((url) => cachePage(url).catch(() => null))))
                .catch(() => null),
        );
    }

    if (type === 'forget-pages') {
        // Saat keluar: salinan halaman (berisi nama penghuni) tidak ditinggal di HP.
        event.waitUntil(caches.delete(PAGES));
    }
});
