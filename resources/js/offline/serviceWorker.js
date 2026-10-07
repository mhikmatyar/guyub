// Pendaftaran service worker (public/sw.js) dan pesan ke sana.
// Service worker hanya ada di alamat aman (https atau localhost); di luar itu
// aplikasi tetap berjalan biasa, hanya tidak bisa dibuka tanpa sinyal.

const supported = () => typeof navigator !== 'undefined' && 'serviceWorker' in navigator;

export function registerServiceWorker() {
    if (!supported()) {
        return;
    }

    window.addEventListener('load', () => {
        navigator.serviceWorker.register('/sw.js').catch(() => null);
    });
}

async function post(message) {
    if (!supported()) {
        return false;
    }

    const registration = await navigator.serviceWorker.ready.catch(() => null);

    if (!registration?.active) {
        return false;
    }

    registration.active.postMessage(message);

    return true;
}

/**
 * Halaman petugas yang dipakai selama ronda. Semuanya disimpan sekaligus, supaya
 * layar serah terima dan konfirmasi pun bisa dibuka tanpa sinyal walau belum pernah dibuka.
 */
export function patrolPages(slug) {
    return ['ronda', 'ronda/input', 'ronda/serah', 'ronda/selesai'].map((path) => `/${slug}/${path}`);
}

/** Siapkan halaman petugas supaya bisa dibuka atau dimuat ulang tanpa sinyal. */
export function prepareOffline(urls = [window.location.pathname]) {
    return post({ type: 'prepare-offline', urls });
}

/** Buang salinan halaman petugas dari HP (saat keluar). */
export function forgetOfflinePages() {
    return post({ type: 'forget-pages' });
}
