import 'fake-indexeddb/auto';
import { beforeEach, describe, expect, it, vi } from 'vitest';
import { db } from './db';
import { applyResults, flushAll, flushSession, mergeRecords, pendingCount, pendingRecords, pruneOldRecords, saveRecord, sessionRecords } from './syncQueue';

const SLUG = 'griya-demo';
const SESSION = 31;

const entry = (houseId, amount, uuid, updatedAt = '2026-10-05T14:00:00.000Z') => ({
    client_uuid: uuid,
    house_id: houseId,
    amount,
    updated_at: updatedAt,
});

const saved = (record, amount = record.amount) => ({
    client_uuid: record.client_uuid,
    house_id: record.house_id,
    status: 'saved',
    amount,
    updated_at: '2026-10-05T21:00:00+07:00',
});

beforeEach(async () => {
    await db.records.clear();
});

describe('antrean di HP (F13-06, F13-08)', () => {
    it('menyimpan ketukan sebagai belum terkirim dan tetap ada setelah database dibuka ulang', async () => {
        await saveRecord(SLUG, SESSION, entry(1, 500, 'u1'));
        await saveRecord(SLUG, SESSION, entry(2, 1000, 'u2'));

        // Meniru aplikasi ditutup lalu dibuka lagi.
        db.close();
        await db.open();

        expect(await pendingCount(SLUG)).toBe(2);
        expect((await pendingRecords(SLUG, SESSION)).map((record) => record.amount).sort()).toEqual([1000, 500]);
    });

    it('satu rumah hanya punya satu catatan: ketukan baru menimpa yang lama', async () => {
        await saveRecord(SLUG, SESSION, entry(1, 500, 'u1'));
        await saveRecord(SLUG, SESSION, entry(1, 2000, 'u2'));

        const records = await sessionRecords(SLUG, SESSION);

        expect(records).toHaveLength(1);
        expect(records[0]).toMatchObject({ amount: 2000, client_uuid: 'u2', synced: 0 });
    });

    it('memisahkan catatan per sesi dan per perumahan', async () => {
        await saveRecord(SLUG, SESSION, entry(1, 500, 'u1'));
        await saveRecord(SLUG, 32, entry(1, 1000, 'u2'));
        await saveRecord('lain', SESSION, entry(1, 2000, 'u3'));

        expect(await pendingRecords(SLUG, SESSION)).toHaveLength(1);
        expect(await pendingCount(SLUG)).toBe(2);
        expect(await pendingCount('lain')).toBe(1);
    });
});

describe('applyResults', () => {
    it('menandai terkirim dan memakai nilai server', async () => {
        await saveRecord(SLUG, SESSION, entry(1, 500, 'u1'));

        const applied = await applyResults(SLUG, SESSION, [{ client_uuid: 'u1', house_id: 1, status: 'stale', amount: 2000, updated_at: 'x' }]);

        expect(applied).toEqual([{ house_id: 1, status: 'stale', amount: 2000, message: undefined }]);
        expect(await pendingCount(SLUG)).toBe(0);
        expect((await sessionRecords(SLUG, SESSION))[0]).toMatchObject({ amount: 2000, synced: 1 });
    });

    it('membiarkan catatan yang diketuk ulang sejak dikirim tetap antre', async () => {
        await saveRecord(SLUG, SESSION, entry(1, 500, 'u1'));
        const sent = (await pendingRecords(SLUG, SESSION))[0];
        await saveRecord(SLUG, SESSION, entry(1, 2000, 'u2'));

        const applied = await applyResults(SLUG, SESSION, [saved(sent)]);

        expect(applied).toEqual([]);
        expect((await pendingRecords(SLUG, SESSION))[0]).toMatchObject({ amount: 2000, client_uuid: 'u2' });
    });

    it('membuang catatan yang ditolak server', async () => {
        await saveRecord(SLUG, SESSION, entry(1, 500, 'u1'));

        const applied = await applyResults(SLUG, SESSION, [{ client_uuid: 'u1', house_id: 1, status: 'rejected', message: 'Rumah ini tidak berpenghuni.' }]);

        expect(applied[0]).toMatchObject({ status: 'rejected', message: 'Rumah ini tidak berpenghuni.' });
        expect(await sessionRecords(SLUG, SESSION)).toEqual([]);
    });
});

describe('flushSession (F13-07)', () => {
    it('mengirim semua yang antre lalu mengosongkan antrean', async () => {
        await saveRecord(SLUG, SESSION, entry(1, 500, 'u1'));
        await saveRecord(SLUG, SESSION, entry(2, 0, 'u2'));
        const send = vi.fn(async (url, entries) => ({ ok: true, results: entries.map((item) => saved(item)) }));

        const result = await flushSession(SLUG, SESSION, send);

        expect(send).toHaveBeenCalledWith('/griya-demo/ronda/sesi/31/sync', [
            { client_uuid: 'u1', house_id: 1, amount: 500, updated_at: '2026-10-05T14:00:00.000Z' },
            { client_uuid: 'u2', house_id: 2, amount: 0, updated_at: '2026-10-05T14:00:00.000Z' },
        ]);
        expect(result.ok).toBe(true);
        expect(result.applied).toHaveLength(2);
        expect(await pendingCount(SLUG)).toBe(0);
    });

    it('tanpa sinyal: antrean tetap utuh untuk dicoba lagi', async () => {
        await saveRecord(SLUG, SESSION, entry(1, 500, 'u1'));

        const result = await flushSession(SLUG, SESSION, async () => ({ ok: false, kind: 'offline' }));

        expect(result).toEqual({ ok: false, kind: 'offline', applied: [] });
        expect(await pendingCount(SLUG)).toBe(1);
    });

    it('login berakhir: antrean tetap utuh sampai petugas masuk lagi', async () => {
        await saveRecord(SLUG, SESSION, entry(1, 500, 'u1'));

        await flushSession(SLUG, SESSION, async () => ({ ok: false, kind: 'expired', message: 'x' }));

        expect(await pendingCount(SLUG)).toBe(1);
    });

    it('sesi terkunci: antrean dibuang karena tidak akan pernah diterima', async () => {
        await saveRecord(SLUG, SESSION, entry(1, 500, 'u1'));

        const result = await flushSession(SLUG, SESSION, async () => ({ ok: false, kind: 'locked', message: 'Sudah dikonfirmasi.' }));

        expect(result.kind).toBe('locked');
        expect(await pendingCount(SLUG)).toBe(0);
    });

    it('tidak memanggil server bila tidak ada yang antre', async () => {
        const send = vi.fn();

        expect(await flushSession(SLUG, SESSION, send)).toEqual({ ok: true, applied: [], submitted: false });
        expect(send).not.toHaveBeenCalled();
    });
});

describe('flushAll (F13-10)', () => {
    it('mengirim antrean semua sesi dan melaporkan sisa', async () => {
        await saveRecord(SLUG, SESSION, entry(1, 500, 'u1'));
        await saveRecord(SLUG, 32, entry(2, 1000, 'u2'));
        const send = vi.fn(async (url, entries) => ({ ok: true, results: entries.map((item) => saved(item)) }));

        expect(await flushAll(SLUG, send)).toBe(0);
        expect(send).toHaveBeenCalledTimes(2);
    });

    it('berhenti di sesi pertama bila tanpa sinyal dan melaporkan yang tersisa', async () => {
        await saveRecord(SLUG, SESSION, entry(1, 500, 'u1'));
        await saveRecord(SLUG, 32, entry(2, 1000, 'u2'));
        const send = vi.fn(async () => ({ ok: false, kind: 'offline' }));

        expect(await flushAll(SLUG, send)).toBe(2);
        expect(send).toHaveBeenCalledTimes(1);
    });
});

describe('mergeRecords (F13-08, F13-11)', () => {
    const blocks = () => [
        {
            block: 'A',
            houses: [
                { id: 1, code: 'A-01', occupant: 'Pak Anwar', amount: null, updated_at: null },
                { id: 2, code: 'A-02', occupant: 'Pak Budi', amount: 500, updated_at: '2026-10-05T21:00:00+07:00' },
                { id: 3, code: 'A-03', occupant: 'Pak Catur', amount: 1000, updated_at: '2026-10-05T21:30:00+07:00' },
                { id: 4, code: 'A-04', occupant: null, amount: null, updated_at: null },
            ],
        },
    ];

    it('catatan yang belum terkirim selalu tampil di atas data halaman', () => {
        const data = blocks();

        const pending = mergeRecords(data, [
            { house_id: 1, amount: 2000, synced: 0, updated_at: '2026-10-05T14:10:00.000Z' },
            { house_id: 3, amount: 0, synced: 0, updated_at: '2026-10-05T10:00:00.000Z' },
        ]);

        expect(pending).toBe(2);
        expect(data[0].houses.map((house) => house.amount)).toEqual([2000, 500, 0, null]);
    });

    it('catatan terkirim hanya dipakai bila lebih baru dari data halaman (halaman dari simpanan lama)', () => {
        const data = blocks();

        const pending = mergeRecords(data, [
            { house_id: 1, amount: 5000, synced: 1, updated_at: '2026-10-05T21:10:00+07:00' },
            { house_id: 2, amount: 9999, synced: 1, updated_at: '2026-10-05T20:00:00+07:00' },
            { house_id: 3, amount: 2000, synced: 1, updated_at: '2026-10-05T21:45:00+07:00' },
        ]);

        expect(pending).toBe(0);
        expect(data[0].houses.map((house) => house.amount)).toEqual([5000, 500, 2000, null]);
    });

    it('rumah yang berubah di server sejak HP ini terakhir melihatnya diberi tanda, dengan nilai server', () => {
        // HP ini terakhir melihat A-02 pukul 20.00 (saat diisinya); server sekarang 21.00 dari petugas lain.
        const seen = { 2: '2026-10-05T20:00:00+07:00', 3: '2026-10-05T21:30:00+07:00' };
        const data = blocks();

        mergeRecords(data, [
            { house_id: 2, amount: 9999, synced: 1, updated_at: '2026-10-05T20:00:00+07:00' },
            // A-03 diisi HP ini pukul 21.45, lebih baru dari server: tidak ada tanda.
            { house_id: 3, amount: 2000, synced: 1, updated_at: '2026-10-05T21:45:00+07:00' },
        ], seen);

        expect(data[0].houses[1].changedElsewhere).toBe(true);
        expect(data[0].houses[1].amount).toBe(500);
        expect(data[0].houses[2].changedElsewhere).toBeFalsy();
        expect(data[0].houses[2].amount).toBe(2000);
    });

    it('rumah yang diubah petugas lain setelah halaman dibuka diberi tanda walau HP ini belum pernah mengisinya', () => {
        const seen = {};

        // Halaman dibuka: A-01 belum berisi nominal, A-02 berisi 500 dari 21.00.
        mergeRecords(blocks(), [], seen);

        // Pak B lalu mengisi A-01 pukul 21.10 dari HP lain. Pak A memuat ulang halaman.
        const reloaded = blocks();
        reloaded[0].houses[0].amount = 1000;
        reloaded[0].houses[0].updated_at = '2026-10-05T21:10:00+07:00';
        mergeRecords(reloaded, [], seen);

        expect(reloaded[0].houses[0].changedElsewhere).toBe(true);
        expect(reloaded[0].houses[0].amount).toBe(1000);
        expect(reloaded[0].houses[1].changedElsewhere).toBeFalsy();
    });

    it('tanpa perubahan di server, pemuatan berikutnya tidak memberi tanda', () => {
        const seen = {};

        mergeRecords(blocks(), [], seen);
        const again = blocks();
        mergeRecords(again, [], seen);

        expect(again[0].houses.some((house) => house.changedElsewhere)).toBe(false);
    });

    it('tanpa data seen (mis. penyimpanan tidak tersedia) tidak ada tanda, dan layar tetap jalan', () => {
        const data = blocks();

        mergeRecords(data, [{ house_id: 2, amount: 9999, synced: 1, updated_at: '2026-10-05T20:00:00+07:00' }]);

        expect(data[0].houses.some((house) => house.changedElsewhere)).toBe(false);
        expect(data[0].houses[1].amount).toBe(500);
    });

    it('mengabaikan catatan untuk rumah yang tidak berpenghuni atau tidak ada di layar', () => {
        const data = blocks();

        expect(mergeRecords(data, [{ house_id: 4, amount: 500, synced: 0 }, { house_id: 99, amount: 500, synced: 0 }])).toBe(0);
        expect(data[0].houses[3].amount).toBeNull();
    });
});

describe('pruneOldRecords', () => {
    it('hanya membuang catatan terkirim yang sudah lama; yang belum terkirim tidak pernah dibuang', async () => {
        const now = Date.now();
        const old = now - 4 * 24 * 60 * 60 * 1000;

        await saveRecord(SLUG, SESSION, entry(1, 500, 'u1'));
        await saveRecord(SLUG, SESSION, entry(2, 500, 'u2'));
        await saveRecord(SLUG, SESSION, entry(3, 500, 'u3'));
        await db.records.update(`${SLUG}:${SESSION}:1`, { synced: 1, stored_at: old });
        await db.records.update(`${SLUG}:${SESSION}:2`, { synced: 0, stored_at: old });
        await db.records.update(`${SLUG}:${SESSION}:3`, { synced: 1, stored_at: now });

        await pruneOldRecords(now);

        expect((await sessionRecords(SLUG, SESSION)).map((record) => record.house_id).sort()).toEqual([2, 3]);
    });
});
