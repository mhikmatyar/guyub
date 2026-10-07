import { sendEntries } from '@/lib/patrolSync';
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
}

/** Semua catatan satu sesi yang ada di HP (terkirim maupun belum). */
export function sessionRecords(slug, sessionId) {
    return db.records.where('scope').equals(scopeKey(slug, sessionId)).toArray();
}

/** Catatan satu sesi yang belum dipastikan server. */
export async function pendingRecords(slug, sessionId) {
    return (await sessionRecords(slug, sessionId)).filter((record) => record.synced === 0);
}

/** Jumlah catatan yang belum terkirim di perumahan ini, dari semua sesi. */
export function pendingCount(slug) {
    return db.records.where('[slug+synced]').equals([slug, 0]).count();
}

/**
 * Gabungkan data dari server (props halaman, bisa saja salinan lama saat tanpa sinyal)
 * dengan catatan di HP. Catatan yang belum terkirim selalu menang; catatan yang sudah
 * terkirim hanya dipakai bila lebih baru daripada data halaman.
 *
 * Mengubah `blocks` di tempat dan mengembalikan jumlah catatan yang belum terkirim.
 */
export function mergeRecords(blocks, records) {
    const byHouse = new Map(records.map((record) => [record.house_id, record]));
    let pending = 0;

    for (const block of blocks) {
        for (const house of block.houses) {
            const record = byHouse.get(house.id);

            if (!record || house.occupant === null) {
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
 * Kirim catatan satu sesi yang masih antre.
 *
 * Hasil: { ok: true, applied } | { ok: false, kind: 'offline' | 'locked' | 'expired' | 'error', message }.
 * Saat sesi terkunci atau kiriman ditolak seluruhnya, antrean sesi itu dibuang (tidak akan pernah diterima).
 */
export async function flushSession(slug, sessionId, send = sendEntries) {
    const pending = await pendingRecords(slug, sessionId);

    if (pending.length === 0) {
        return { ok: true, applied: [] };
    }

    const entries = pending.map(({ client_uuid, house_id, amount, updated_at }) => ({ client_uuid, house_id, amount, updated_at }));
    const result = await send(`/${slug}/ronda/sesi/${sessionId}/sync`, entries);

    if (result.ok) {
        return { ok: true, applied: await applyResults(slug, sessionId, result.results) };
    }

    if (result.kind === 'locked' || result.kind === 'error') {
        await db.records.bulkDelete(pending.map((record) => record.key));
    }

    return result;
}

/**
 * Kirim antrean semua sesi di perumahan ini (dipakai beranda petugas dan sebelum keluar).
 * Mengembalikan jumlah catatan yang masih belum terkirim.
 */
export async function flushAll(slug, send = sendEntries) {
    const pending = await db.records.where('[slug+synced]').equals([slug, 0]).toArray();
    const sessionIds = [...new Set(pending.map((record) => record.session_id))];

    for (const sessionId of sessionIds) {
        const result = await flushSession(slug, sessionId, send);

        // Tanpa sinyal atau login berakhir: sesi berikutnya pun tidak akan berhasil.
        if (!result.ok && (result.kind === 'offline' || result.kind === 'expired')) {
            break;
        }
    }

    return pendingCount(slug);
}

/** Buang catatan yang sudah terkirim dan sudah lama, supaya penyimpanan HP tidak menumpuk. */
export function pruneOldRecords(now = Date.now()) {
    return db.records
        .where('stored_at')
        .below(now - KEEP_SYNCED_MS)
        .filter((record) => record.synced === 1)
        .delete();
}
