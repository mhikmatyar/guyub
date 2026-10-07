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

/** Siapkan layar petugas yang sedang terbuka supaya bisa dimuat ulang tanpa sinyal. */
export function prepareOffline(url = window.location.href) {
    return post({ type: 'prepare-offline', url });
}

/** Buang salinan halaman petugas dari HP (saat keluar). */
export function forgetOfflinePages() {
    return post({ type: 'forget-pages' });
}
