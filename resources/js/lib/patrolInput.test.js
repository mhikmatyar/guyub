import { afterEach, describe, expect, it, vi } from 'vitest';
import { activeHouses, keypadAppend, keypadBackspace, progress, recordedTotal, uuid } from './patrolInput';

const UUID_V4 = /^[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/;

const blocks = [
    {
        block: 'A',
        houses: [
            { id: 1, code: 'A-01', occupant: 'Pak Anwar', amount: 500 },
            { id: 2, code: 'A-02', occupant: 'Pak Budi', amount: 0 },
            { id: 3, code: 'A-03', occupant: 'Pak Catur', amount: null },
            { id: 4, code: 'A-04', occupant: null, amount: null },
        ],
    },
    {
        block: 'B',
        houses: [
            { id: 5, code: 'B-01', occupant: 'Pak Dodi', amount: 15000 },
            { id: 6, code: 'B-02', occupant: 'Pak Eko' },
        ],
    },
];

describe('progress (F04-14)', () => {
    it('menghitung rumah berpenghuni yang sudah dicatat, termasuk yang dicatat 0', () => {
        expect(progress(blocks)).toEqual({ done: 3, total: 5 });
    });

    it('tidak menghitung rumah tidak berpenghuni (F04-13)', () => {
        expect(activeHouses(blocks).map((house) => house.code)).toEqual(['A-01', 'A-02', 'A-03', 'B-01', 'B-02']);
    });

    it('aman untuk perumahan tanpa rumah', () => {
        expect(progress([])).toEqual({ done: 0, total: 0 });
    });
});

describe('recordedTotal', () => {
    it('menjumlahkan nominal yang sudah dicatat', () => {
        expect(recordedTotal(blocks)).toBe(15500);
    });
});

describe('keypad Lainnya (F04-11)', () => {
    it('menyusun 15.000 dari ketukan 1, 5, 000', () => {
        let value = 0;

        for (const key of ['1', '5', '000']) {
            value = keypadAppend(value, key, 10000000);
        }

        expect(value).toBe(15000);
    });

    it('mengabaikan nol di depan dan ketukan yang melewati batas', () => {
        expect(keypadAppend(0, '0', 10000000)).toBe(0);
        expect(keypadAppend(0, '000', 10000000)).toBe(0);
        expect(keypadAppend(10000000, '0', 10000000)).toBe(10000000);
        expect(keypadAppend(9999, '000', 10000000)).toBe(9999000);
        expect(keypadAppend(99999, '000', 10000000)).toBe(99999);
    });

    it('menghapus satu angka terakhir', () => {
        expect(keypadBackspace(15000)).toBe(1500);
        expect(keypadBackspace(7)).toBe(0);
        expect(keypadBackspace(0)).toBe(0);
    });
});

describe('uuid', () => {
    afterEach(() => vi.unstubAllGlobals());

    it('menghasilkan UUID v4 yang berbeda-beda', () => {
        const first = uuid();

        expect(first).toMatch(UUID_V4);
        expect(uuid()).not.toBe(first);
    });

    it('tetap bekerja tanpa crypto.randomUUID (alamat jaringan lokal tanpa https)', () => {
        vi.stubGlobal('crypto', { getRandomValues: (bytes) => bytes.fill(171) });
        expect(uuid()).toMatch(UUID_V4);

        vi.stubGlobal('crypto', undefined);
        expect(uuid()).toMatch(UUID_V4);
    });
});
