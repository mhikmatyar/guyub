import { sendEntries, sendSubmission } from '@/lib/patrolSync';
import { db, recordKey, scopeKey } from './db';

// Antrean catatan jimpitan yang tersimpan di HP (PRD F-13).
// Setiap ketukan ditulis ke IndexedDB dulu, baru dikirim; jadi catatan tidak hilang
// walau sinyal putus, aplikasi ditutup, atau HP terkunci.

/** Catatan yang sudah terkirim disimpan sebentar supaya layar tetap benar saat dibuka tanpa sinyal. */
const KEEP_SYNCED_MS = 3 * 24 * 60 * 60 * 1000;

/**
 * Simpan satu ketukan ke HP (menimpa catatan rumah yang sama) dan tandai belum terkirim.
 */
export async function saveRecord(slug, sessionId, entry) {
    await db.records.put({
        key: recordKey(slug, sessionId, entry.house_id),
        scope: scopeKey(slug, sessionId),
        slug,
        session_id: sessionId,
        synced: 0,
        client_uuid: entry.client_uuid,
        house_id: entry.house_id,
        amount: entry.amount,
        updated_at: entry.updated_at,
        stored_at: Date.now(),
    });

    // Rumah ini sekarang milik HP ini: perubahan dari petugas lain harus dibandingkan dengan waktu ini.
    const seen = loadSeen(slug, sessionId);
    seen[entry.house_id] = entry.updated_at;
    saveSeen(slug, sessionId, seen);
}

/**
 * Waktu ubah tiap rumah yang terakhir dilihat HP ini (T-72). Disimpan per sesi di localStorage:
 * hanya dipakai untuk tanda "diubah petugas lain", jadi bila hilang tandanya hanya tidak muncul.
 */
const seenKey = (slug, sessionId) => `guyub.seen.${slug}.${sessionId}`;

export function loadSeen(slug, sessionId) {
    try {
        return JSON.parse(globalThis.localStorage.getItem(seenKey(slug, sessionId)) ?? '{}') ?? {};
    } catch {
        return {};
    }
}

export function saveSeen(slug, sessionId, seen) {
    try {
        globalThis.localStorage.setItem(seenKey(slug, sessionId), JSON.stringify(seen));
    } catch {
        // Penyimpanan tidak tersedia (mis. mode penyamaran): tanda tidak muncul, layar tetap jalan.
    }
}

/** Semua catatan satu sesi yang ada di HP (terkirim maupun belum). */
export function sessionRecords(slug, sessionId) {
    return db.records.where('scope').equals(scopeKey(slug, sessionId)).toArray();
}

/** Catatan satu sesi yang belum dipastikan server. */
export async function pendingRecords(slug, sessionId) {
    return (await sessionRecords(slug, sessionId)).filter((record) => record.synced === 0);
}

/** Jumlah yang belum terkirim di perumahan ini, dari semua sesi: catatan rumah + laporan yang belum diserahkan. */
export async function pendingCount(slug) {
    const [records, submissions] = await Promise.all([
        db.records.where('[slug+synced]').equals([slug, 0]).count(),
        db.submissions.where('[slug+synced]').equals([slug, 0]).count(),
    ]);

    return records + submissions;
}

/** Catat di HP bahwa laporan sesi ini diserahkan; dikirim setelah semua catatan rumahnya terkirim. */
export async function queueSubmission(slug, sessionId) {
    await db.submissions.put({ key: scopeKey(slug, sessionId), slug, session_id: sessionId, synced: 0, stored_at: Date.now() });
}

/** Status serah terima sesi ini di HP: null (belum pernah), atau { synced: 0 | 1, session? }. */
export async function submissionOf(slug, sessionId) {
    return (await db.submissions.get(scopeKey(slug, sessionId))) ?? null;
}

/**
 * Gabungkan data dari server (props halaman, bisa saja salinan lama saat tanpa sinyal)
 * dengan catatan di HP. Catatan yang belum terkirim selalu menang; catatan yang sudah
 * terkirim hanya dipakai bila lebih baru daripada data halaman.
 *
 * Mengubah `blocks` di tempat dan mengembalikan jumlah catatan yang belum terkirim.
 */
export function mergeRecords(blocks, records, seen = null) {
    const byHouse = new Map(records.map((record) => [record.house_id, record]));
    let pending = 0;

    for (const block of blocks) {
        for (const house of block.houses) {
            if (house.occupant === null) {
                continue;
            }

            // T-72: nilai server yang lebih baru daripada yang terakhir dilihat HP ini berarti diubah petugas lain.
            // Tanda bertahan sampai rumah itu diisi lagi dari HP ini (saveRecord memperbarui $seen).
            if (seen) {
                const seenAt = seen[house.id];

                if (seenAt === undefined) {
                    // Pertama kali HP ini melihat rumah ini: jadikan titik awal, belum ada perubahan.
                    seen[house.id] = house.updated_at ?? '';
                } else if (house.updated_at && (seenAt === '' || new Date(house.updated_at) > new Date(seenAt))) {
                    house.changedElsewhere = true;
                }
            }

            const record = byHouse.get(house.id);

            if (!record) {
                continue;
            }

            if (record.synced === 0) {
                house.amount = record.amount;
                pending += 1;
            } else if (!house.updated_at || new Date(record.updated_at) > new Date(house.updated_at)) {
                house.amount = record.amount;
                house.updated_at = record.updated_at;
            }
        }
    }

    return pending;
}

/**
 * Terapkan jawaban server untuk satu batch.
 * Catatan yang sudah diketuk ulang sejak dikirim (client_uuid berbeda) dibiarkan tetap antre.
 *
 * Mengembalikan daftar { house_id, status, amount, message } untuk memperbarui layar.
 */
export async function applyResults(slug, sessionId, results) {
    const applied = [];

    await db.transaction('rw', db.records, async () => {
        for (const result of results) {
            if (result.house_id === null || result.house_id === undefined) {
                continue;
            }

            const key = recordKey(slug, sessionId, result.house_id);
            const record = await db.records.get(key);

            if (!record || record.client_uuid !== result.client_uuid) {
                continue;
            }

            if (result.status === 'rejected') {
                // Ditolak server: tidak ada gunanya dikirim ulang.
                await db.records.delete(key);
            } else {
                // "saved" maupun "stale": pakai nilai yang berlaku di server.
                await db.records.update(key, {
                    synced: 1,
                    amount: result.amount,
                    updated_at: result.updated_at,
                    stored_at: Date.now(),
                });
            }

            applied.push({ house_id: result.house_id, status: result.status, amount: result.amount, message: result.message });
        }
    });

    return applied;
}

/**
 * Kirim yang masih antre untuk satu sesi: catatan rumah dulu, lalu (bila ada) serah terima laporannya.
 *
 * Hasil: { ok: true, applied, submitted } (submitted true bila laporan sudah diterima server)
 * atau { ok: false, kind: 'offline' | 'locked' | 'expired' | 'error', message, applied }.
 * Saat sesi terkunci atau kiriman ditolak seluruhnya, antrean itu dibuang (tidak akan pernah diterima).
 */
export async function flushSession(slug, sessionId, send = sendEntries, submit = sendSubmission) {
    const key = scopeKey(slug, sessionId);
    const pending = await pendingRecords(slug, sessionId);
    const submission = await db.submissions.get(key);
    let applied = [];

    if (pending.length > 0) {
        const entries = pending.map(({ client_uuid, house_id, amount, updated_at }) => ({ client_uuid, house_id, amount, updated_at }));
        const result = await send(`/${slug}/ronda/sesi/${sessionId}/sync`, entries);

        if (result.ok) {
            applied = await applyResults(slug, sessionId, result.results);
        } else {
            if (result.kind === 'locked' || result.kind === 'error') {
                await db.records.bulkDelete(pending.map((record) => record.key));
            }

            // Terkunci karena laporannya sudah diserahkan dari HP lain: serah terima kita tinggal dipastikan.
            if (!(result.kind === 'locked' && submission?.synced === 0)) {
                return { ...result, applied };
            }
        }
    }

    if (!submission || submission.synced === 1) {
        return { ok: true, applied, submitted: submission?.synced === 1 };
    }

    // Ada ketukan baru selagi mengirim: laporan baru diserahkan setelah semuanya terkirim.
    if ((await pendingRecords(slug, sessionId)).length > 0) {
        return { ok: true, applied, submitted: false };
    }

    const result = await submit(`/${slug}/ronda/sesi/${sessionId}/serah`);

    if (result.ok) {
        await db.submissions.update(key, { synced: 1, session: result.session, stored_at: Date.now() });

        return { ok: true, applied, submitted: true, session: result.session };
    }

    // Ditolak server (mis. masih ada rumah belum dicek): batalkan, petugas kembali ke layar serah terima.
    if (result.kind === 'locked' || result.kind === 'error') {
        await db.submissions.delete(key);
    }

    return { ...result, applied };
}

/**
 * Kirim antrean semua sesi di perumahan ini (dipakai beranda petugas dan sebelum keluar).
 * Mengembalikan jumlah catatan yang masih belum terkirim.
 */
export async function flushAll(slug, send = sendEntries, submit = sendSubmission) {
    const pending = [
        ...(await db.records.where('[slug+synced]').equals([slug, 0]).toArray()),
        ...(await db.submissions.where('[slug+synced]').equals([slug, 0]).toArray()),
    ];
    const sessionIds = [...new Set(pending.map((item) => item.session_id))];

    for (const sessionId of sessionIds) {
        const result = await flushSession(slug, sessionId, send, submit);

        // Tanpa sinyal atau login berakhir: sesi berikutnya pun tidak akan berhasil.
        if (!result.ok && (result.kind === 'offline' || result.kind === 'expired')) {
            break;
        }
    }

    return pendingCount(slug);
}

/** Buang yang sudah terkirim dan sudah lama, supaya penyimpanan HP tidak menumpuk. */
export async function pruneOldRecords(now = Date.now()) {
    const deleteOldAndSent = (table) =>
        table
            .where('stored_at')
            .below(now - KEEP_SYNCED_MS)
            .filter((item) => item.synced === 1)
            .delete();

    await deleteOldAndSent(db.records);
    await deleteOldAndSent(db.submissions);
}
