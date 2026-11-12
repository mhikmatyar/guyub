import { afterEach, describe, expect, it, vi } from 'vitest';
import { activeHouses, keypadAppend, keypadBackspace, matchesSearch, progress, recordedTotal, uuid, visibleBlocks } from './patrolInput';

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

describe('matchesSearch (F04-16)', () => {
    const house = (code, occupant = 'Pak Anwar') => ({ code, occupant, amount: null });
    const codes = (term) =>
        ['A-07', 'A-17', 'A-70', 'B-07', 'C-12A'].filter((code) => matchesSearch(house(code), term));

    it('nomor: "7" cocok dengan 07 dan 70, tidak dengan 17', () => {
        expect(codes('7')).toEqual(['A-07', 'A-70', 'B-07']);
        expect(codes('07')).toEqual(['A-07', 'B-07']);
        expect(codes('12')).toEqual(['C-12A']);
    });

    it('kode: dengan atau tanpa strip, nol, spasi, dan huruf kecil', () => {
        for (const term of ['A7', 'a7', 'A07', 'a-07', 'A 7', ' A-7 ']) {
            expect(codes(term)).toContain('A-07');
            expect(codes(term)).not.toContain('B-07');
        }

        expect(codes('A')).toEqual(['A-07', 'A-17', 'A-70']);
        expect(codes('A1')).toEqual(['A-17']);
    });

    it('kode nomor saja (T-68): "16" cocok dengan 16 dan 165, tidak dengan 116', () => {
        const numbers = (term) => ['7', '16', '116', '165', '12A'].filter((code) => matchesSearch(house(code), term));

        expect(numbers('16')).toEqual(['16', '165']);
        expect(numbers('165')).toEqual(['165']);
        expect(numbers('07')).toEqual(['7']);
        expect(numbers('12a')).toEqual(['12A']);
        expect(numbers('9')).toEqual([]);
    });

    it('nama penghuni: potongan nama, tanpa membedakan huruf besar', () => {
        expect(matchesSearch(house('A-01', 'Pak Dodi Santoso'), 'dodi')).toBe(true);
        expect(matchesSearch(house('A-01', 'Pak Dodi Santoso'), 'SANTO')).toBe(true);
        expect(matchesSearch(house('A-01', 'Pak Dodi Santoso'), 'budi')).toBe(false);
        expect(matchesSearch(house('A-01', null), 'dodi')).toBe(false);
        // Satu-dua huruf dianggap blok/nomor, bukan nama.
        expect(matchesSearch(house('B-01', 'Pak Anwar'), 'a')).toBe(false);
        expect(matchesSearch(house('B-01', 'Pak Anwar'), 'an')).toBe(false);
        expect(matchesSearch(house('B-01', 'Pak Anwar'), 'anw')).toBe(true);
    });

    it('kata kunci kosong cocok dengan semua rumah', () => {
        expect(codes('')).toHaveLength(5);
        expect(codes('   ')).toHaveLength(5);
        expect(codes(null)).toHaveLength(5);
    });
});

describe('visibleBlocks (F04-17, F04-18)', () => {
    const shown = (term, filter) => visibleBlocks(blocks, term, filter).flatMap((block) => block.houses.map((house) => house.code));

    it('Semua menampilkan semua rumah, termasuk yang tak dihuni', () => {
        expect(shown('', 'all')).toEqual(['A-01', 'A-02', 'A-03', 'A-04', 'B-01', 'B-02']);
    });

    it('Belum hanya rumah berpenghuni yang belum dicatat', () => {
        expect(shown('', 'todo')).toEqual(['A-03', 'B-02']);
        expect(shown('', 'todo')).toHaveLength(progress(blocks).total - progress(blocks).done);
    });

    it('Sudah hanya rumah yang sudah dicatat, termasuk yang dicatat 0', () => {
        expect(shown('', 'done')).toEqual(['A-01', 'A-02', 'B-01']);
    });

    it('pencarian dan filter bekerja bersamaan, dan blok tanpa hasil disembunyikan', () => {
        expect(shown('2', 'todo')).toEqual(['B-02']);
        expect(visibleBlocks(blocks, '2', 'todo').map((block) => block.block)).toEqual(['B']);
        expect(visibleBlocks(blocks, 'zzz', 'all')).toEqual([]);
    });

    it('tidak mengubah data aslinya', () => {
        visibleBlocks(blocks, 'A', 'done');
        expect(blocks[0].houses).toHaveLength(4);
    });
});
