// Pengiriman catatan jimpitan ke server (endpoint sinkron batch, ARCHITECTURE §6).

function xsrfToken() {
    const cookie = document.cookie.split('; ').find((item) => item.startsWith('XSRF-TOKEN='));

    return cookie ? decodeURIComponent(cookie.slice('XSRF-TOKEN='.length)) : '';
}

/**
 * Kirim catatan ke server.
 *
 * Hasil:
 * - { ok: true, session, results }  → server menjawab; tiap catatan punya statusnya sendiri
 * - { ok: false, kind: 'offline' }  → tidak ada sinyal / server tidak terjangkau; coba lagi nanti
 * - { ok: false, kind: 'locked', message }  → sesi sudah dikonfirmasi; berhenti mengirim
 * - { ok: false, kind: 'expired', message } → login kelompok sudah berakhir
 * - { ok: false, kind: 'error', message }   → ditolak karena sebab lain
 */
export async function sendEntries(url, entries) {
    const answer = await post(url, { entries });

    return answer.ok ? { ok: true, session: answer.body.session, results: answer.body.results ?? [] } : answer;
}

/**
 * Serahkan laporan sesi ke bendahara. Hasilnya seperti sendEntries; server yang menolak
 * (mis. masih ada rumah belum dicek) menghasilkan { ok: false, kind: 'error', message }.
 */
export async function sendSubmission(url) {
    const answer = await post(url, {});

    return answer.ok ? { ok: true, session: answer.body.session } : answer;
}

async function post(url, payload) {
    let response;

    try {
        response = await fetch(url, {
            method: 'POST',
            credentials: 'same-origin',
            headers: {
                Accept: 'application/json',
                'Content-Type': 'application/json',
                'X-Requested-With': 'XMLHttpRequest',
                'X-XSRF-TOKEN': xsrfToken(),
            },
            body: JSON.stringify(payload),
        });
    } catch {
        return { ok: false, kind: 'offline' };
    }

    const body = await response.json().catch(() => ({}));

    if (response.ok) {
        return { ok: true, body };
    }

    if (response.status === 409) {
        return { ok: false, kind: 'locked', message: body.message ?? 'Catatan malam ini sudah tidak bisa diubah.' };
    }

    // 401 = login kelompok berakhir; 419 = halaman terlalu lama terbuka.
    if (response.status === 401 || response.status === 419) {
        return { ok: false, kind: 'expired', message: 'Sesi masuk sudah berakhir. Masuk lagi untuk melanjutkan.' };
    }

    // Gangguan di server: perlakukan seperti tidak ada sinyal, supaya dicoba lagi.
    if (response.status >= 500) {
        return { ok: false, kind: 'offline' };
    }

    return { ok: false, kind: 'error', message: body.message ?? 'Catatan tidak bisa dikirim.' };
}
