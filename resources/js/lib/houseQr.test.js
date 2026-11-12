import { describe, expect, it } from 'vitest';
import { findHouseByCode, parseHouseQr } from './houseQr';

describe('parseHouseQr (T-69)', () => {
    const sticker = (query) => `https://guyub.omiza.my.id/neikarta-2/ronda/input?${query}`;

    it('membaca kode rumah dari stiker perumahan ini', () => {
        expect(parseHouseQr(sticker('rumah=165&p=1'), 1)).toEqual({ code: '165' });
        expect(parseHouseQr(sticker('rumah=a-07&p=1'), 1)).toEqual({ code: 'A-07' });
        expect(parseHouseQr(sticker('rumah=12A'), 1)).toEqual({ code: '12A' });
    });

    it('tetap berlaku walau alamat perumahan atau domain berganti', () => {
        expect(parseHouseQr('https://guyub.contoh.id/griya-demo/ronda/input?rumah=165&p=1', 1)).toEqual({ code: '165' });
        expect(parseHouseQr('http://localhost:8000/neikarta/ronda/input/?rumah=7&p=1', 1)).toEqual({ code: '7' });
    });

    it('menolak stiker perumahan lain', () => {
        expect(parseHouseQr(sticker('rumah=165&p=2'), 1)).toEqual({ error: 'foreign' });
    });

    it('menolak QR yang bukan stiker Guyub', () => {
        for (const text of ['165', 'halo', '', null, 'https://contoh.id/?rumah=165', sticker('p=1'), 'https://guyub.omiza.my.id/neikarta-2/info?rumah=1']) {
            expect(parseHouseQr(text, 1)).toEqual({ error: 'unknown' });
        }
    });
});

describe('findHouseByCode', () => {
    const blocks = [
        { block: '1', houses: [{ id: 1, code: '7' }, { id: 2, code: '165' }] },
        { block: '2', houses: [{ id: 3, code: '12A' }] },
    ];

    it('mencari tanpa membedakan huruf besar', () => {
        expect(findHouseByCode(blocks, '165')?.id).toBe(2);
        expect(findHouseByCode(blocks, '12a')?.id).toBe(3);
        expect(findHouseByCode(blocks, '16')).toBeNull();
    });
});
