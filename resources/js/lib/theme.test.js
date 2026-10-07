import { describe, expect, it } from 'vitest';
import { applyTheme, storedTheme, THEME_KEY } from './theme';

function memoryStorage(initial = {}) {
    const data = { ...initial };

    return {
        getItem: (key) => (key in data ? data[key] : null),
        setItem: (key, value) => {
            data[key] = String(value);
        },
        data,
    };
}

describe('tema (F-21)', () => {
    it('bawaannya terang bila belum pernah memilih (F21-01)', () => {
        expect(storedTheme(memoryStorage())).toBe('light');
    });

    it('membaca pilihan yang tersimpan di HP ini (F21-03)', () => {
        expect(storedTheme(memoryStorage({ [THEME_KEY]: 'dark' }))).toBe('dark');
    });

    it('mengabaikan nilai yang tidak dikenal dan penyimpanan yang rusak', () => {
        expect(storedTheme(memoryStorage({ [THEME_KEY]: 'ungu' }))).toBe('light');
        expect(storedTheme({ getItem: () => { throw new Error('diblokir'); } })).toBe('light');
        expect(storedTheme(null)).toBe('light');
    });

    it('memasang data-theme di dokumen dan menyimpan pilihannya', () => {
        const root = { dataset: {} };
        const storage = memoryStorage();

        expect(applyTheme('dark', { root, storage })).toBe('dark');
        expect(root.dataset.theme).toBe('dark');
        expect(storage.data[THEME_KEY]).toBe('dark');

        expect(applyTheme('light', { root, storage })).toBe('light');
        expect(root.dataset.theme).toBe('light');
    });

    it('tetap berganti tema walau penyimpanan gagal, dan menolak nilai asing', () => {
        const root = { dataset: {} };

        expect(applyTheme('dark', { root, storage: { setItem: () => { throw new Error('penuh'); } } })).toBe('dark');
        expect(root.dataset.theme).toBe('dark');
        expect(applyTheme('ungu', { root, storage: memoryStorage() })).toBe('light');
    });
});
