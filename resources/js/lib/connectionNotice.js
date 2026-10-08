// Pemberitahuan saat perpindahan halaman atau penyimpanan form gagal karena tidak tersambung (UI-06).
// Tanpa ini, Inertia hanya melempar galat ke konsol dan layar tampak diam.

export const CONNECTION_MESSAGE = 'Tidak tersambung. Periksa sinyal, lalu coba lagi.';

const NOTICE_ID = 'connection-notice';
let timer = null;

/** Tampilkan pemberitahuan di bawah layar selama beberapa detik. */
export function showConnectionNotice(message = CONNECTION_MESSAGE, { doc = globalThis.document, duration = 6000 } = {}) {
    if (!doc?.body) {
        return null;
    }

    let notice = doc.getElementById(NOTICE_ID);

    if (!notice) {
        notice = doc.createElement('div');
        notice.id = NOTICE_ID;
        notice.setAttribute('role', 'alert');
        notice.dataset.testid = 'connection-notice';
        notice.className =
            'fixed inset-x-4 bottom-4 z-50 mx-auto max-w-[440px] rounded-card border border-danger bg-danger-soft px-4 py-3 text-center text-[15px] font-bold text-danger';
        doc.body.appendChild(notice);
    }

    notice.textContent = message;
    clearTimeout(timer);
    timer = setTimeout(() => notice.remove(), duration);

    return notice;
}

/**
 * Pasang pada router Inertia: galat jaringan saat berpindah halaman atau mengirim form
 * ditampilkan sebagai kalimat biasa, bukan dibiarkan senyap.
 */
export function watchConnection(router) {
    // Inertia v3: 'networkError' = permintaan tidak sampai ke server (tanpa sinyal, server mati).
    router.on('networkError', (event) => {
        event.preventDefault();
        showConnectionNotice();
    });
}
