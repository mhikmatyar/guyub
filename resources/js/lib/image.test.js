import { describe, expect, it } from 'vitest';
import { compressImage, fitWithin } from './image';

describe('fitWithin', () => {
    it('mengecilkan sisi terpanjang ke batas tanpa mengubah perbandingan', () => {
        expect(fitWithin(4000, 3000, 1600)).toEqual({ width: 1600, height: 1200 });
        expect(fitWithin(3000, 4000, 1600)).toEqual({ width: 1200, height: 1600 });
    });

    it('tidak pernah memperbesar foto kecil', () => {
        expect(fitWithin(800, 600, 1600)).toEqual({ width: 800, height: 600 });
        expect(fitWithin(1600, 1600, 1600)).toEqual({ width: 1600, height: 1600 });
    });

    it('tidak menghasilkan sisi nol pada foto sangat panjang', () => {
        expect(fitWithin(10000, 2, 1600)).toEqual({ width: 1600, height: 1 });
    });
});

describe('compressImage', () => {
    it('mengembalikan apa adanya bila bukan gambar atau browser tidak sanggup', async () => {
        const text = new File(['halo'], 'catatan.txt', { type: 'text/plain' });
        expect(await compressImage(text)).toBe(text);
        expect(await compressImage(null)).toBe(null);

        // Di lingkungan test tidak ada createImageBitmap: file asli dipakai.
        const photo = new File([new Uint8Array(10)], 'nota.jpg', { type: 'image/jpeg' });
        expect(await compressImage(photo)).toBe(photo);
    });
});
