import 'fake-indexeddb/auto';
import { beforeEach, describe, expect, it, vi } from 'vitest';
import { summary } from '@/lib/patrolInput';
import { db } from './db';
import { flushAll, flushSession, pendingCount, pendingRecords, pruneOldRecords, queueSubmission, saveRecord, submissionOf } from './syncQueue';

const SLUG = 'griya-demo';
const SESSION = 31;

const entry = (houseId, amount, uuid) => ({ client_uuid: uuid, house_id: houseId, amount, updated_at: '2026-10-05T14:00:00.000Z' });
const acceptAll = async (url, entries) => ({
    ok: true,
    results: entries.map((item) => ({ client_uuid: item.client_uuid, house_id: item.house_id, status: 'saved', amount: item.amount, updated_at: 'x' })),
});
const submitted = { id: SESSION, status: 'submitted', recorded_total: 1500, houses_paid: 2, houses_empty: 0 };

beforeEach(async () => {
    await db.records.clear();
    await db.submissions.clear();
});

describe('serah terima lewat antrean di HP (F05-01, F13-13)', () => {
    it('mengirim catatan rumah dulu, baru menyerahkan laporan', async () => {
        await saveRecord(SLUG, SESSION, entry(1, 500, 'u1'));
        await saveRecord(SLUG, SESSION, entry(2, 1000, 'u2'));
        await queueSubmission(SLUG, SESSION);
        const calls = [];
        const send = vi.fn(async (url, entries) => { calls.push('sync'); return acceptAll(url, entries); });
        const submit = vi.fn(async () => { calls.push('serah'); return { ok: true, session: submitted }; });

        expect(await pendingCount(SLUG)).toBe(3);

        const result = await flushSession(SLUG, SESSION, send, submit);

        expect(calls).toEqual(['sync', 'serah']);
        expect(submit).toHaveBeenCalledWith('/griya-demo/ronda/sesi/31/serah');
        expect(result).toMatchObject({ ok: true, submitted: true, session: submitted });
        expect(await pendingCount(SLUG)).toBe(0);
        expect(await submissionOf(SLUG, SESSION)).toMatchObject({ synced: 1, session: submitted });
    });

    it('tanpa sinyal: catatan dan laporan tetap tersimpan di HP dan dikirim belakangan', async () => {
        await saveRecord(SLUG, SESSION, entry(1, 500, 'u1'));
        await queueSubmission(SLUG, SESSION);
        const offline = async () => ({ ok: false, kind: 'offline' });
        const submit = vi.fn(offline);

        const first = await flushSession(SLUG, SESSION, offline, submit);

        expect(first).toMatchObject({ ok: false, kind: 'offline' });
        // Laporan tidak diserahkan sebelum catatan rumahnya sampai.
        expect(submit).not.toHaveBeenCalled();
        expect(await pendingCount(SLUG)).toBe(2);
        expect(await submissionOf(SLUG, SESSION)).toMatchObject({ synced: 0 });

        // Sinyal kembali: lewat flushAll (beranda petugas / sebelum keluar).
        expect(await flushAll(SLUG, acceptAll, async () => ({ ok: true, session: submitted }))).toBe(0);
        expect(await submissionOf(SLUG, SESSION)).toMatchObject({ synced: 1 });
    });

    it('catatan terkirim tetapi serah terimanya belum (sinyal putus di tengah): laporan tetap antre', async () => {
        await saveRecord(SLUG, SESSION, entry(1, 500, 'u1'));
        await queueSubmission(SLUG, SESSION);

        const result = await flushSession(SLUG, SESSION, acceptAll, async () => ({ ok: false, kind: 'offline' }));

        expect(result).toMatchObject({ ok: false, kind: 'offline' });
        expect(result.applied).toHaveLength(1);
        expect(await pendingRecords(SLUG, SESSION)).toHaveLength(0);
        expect(await pendingCount(SLUG)).toBe(1);
    });

    it('server menolak karena masih ada rumah belum dicek (F05-02): serah terima dibatalkan', async () => {
        await queueSubmission(SLUG, SESSION);

        const result = await flushSession(SLUG, SESSION, acceptAll, async () => ({ ok: false, kind: 'error', message: 'Masih 3 rumah belum dicek.' }));

        expect(result).toMatchObject({ ok: false, kind: 'error', message: 'Masih 3 rumah belum dicek.' });
        expect(await submissionOf(SLUG, SESSION)).toBeNull();
        expect(await pendingCount(SLUG)).toBe(0);
    });

    it('laporan sudah diserahkan dari HP lain: catatan susulan dibuang, serah terima dipastikan', async () => {
        await saveRecord(SLUG, SESSION, entry(1, 500, 'u1'));
        await queueSubmission(SLUG, SESSION);
        const locked = async () => ({ ok: false, kind: 'locked', message: 'Laporan malam ini sudah diserahkan.' });

        const result = await flushSession(SLUG, SESSION, locked, async () => ({ ok: true, session: submitted }));

        expect(result).toMatchObject({ ok: true, submitted: true });
        expect(await pendingCount(SLUG)).toBe(0);
    });

    it('menyerahkan dua kali tidak membuat dua permintaan tersimpan, dan tidak mengirim ulang yang sudah sampai', async () => {
        await queueSubmission(SLUG, SESSION);
        await queueSubmission(SLUG, SESSION);
        const submit = vi.fn(async () => ({ ok: true, session: submitted }));

        await flushSession(SLUG, SESSION, acceptAll, submit);
        const again = await flushSession(SLUG, SESSION, acceptAll, submit);

        expect(await db.submissions.count()).toBe(1);
        expect(submit).toHaveBeenCalledTimes(1);
        expect(again).toEqual({ ok: true, applied: [], submitted: true });
    });

    it('serah terima yang belum terkirim tidak pernah dibuang saat pembersihan', async () => {
        const old = Date.now() - 10 * 24 * 60 * 60 * 1000;

        await queueSubmission(SLUG, SESSION);
        await queueSubmission(SLUG, 32);
        await db.submissions.update(`${SLUG}:${SESSION}`, { stored_at: old });
        await db.submissions.update(`${SLUG}:32`, { stored_at: old, synced: 1 });

        await pruneOldRecords();

        expect(await submissionOf(SLUG, SESSION)).not.toBeNull();
        expect(await submissionOf(SLUG, 32)).toBeNull();
    });
});

describe('summary', () => {
    it('menghitung total, rumah setor, rumah kosong, dan yang belum dicek', () => {
        const blocks = [
            {
                block: 'A',
                houses: [
                    { id: 1, occupant: 'Pak Anwar', amount: 500 },
                    { id: 2, occupant: 'Pak Budi', amount: 0 },
                    { id: 3, occupant: 'Pak Catur', amount: null },
                    { id: 4, occupant: null, amount: null },
                    { id: 5, occupant: 'Pak Dodi', amount: 15000 },
                ],
            },
        ];

        expect(summary(blocks)).toEqual({ total: 15500, paid: 2, empty: 1, unchecked: 1, houses: 4 });
        expect(summary([])).toEqual({ total: 0, paid: 0, empty: 0, unchecked: 0, houses: 0 });
    });
});
